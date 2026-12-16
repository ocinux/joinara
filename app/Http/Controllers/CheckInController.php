<?php

namespace App\Http\Controllers;

use App\Models\CheckIn;
use App\Models\Event;
use App\Models\Guest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CheckInController extends Controller
{
    private const RECENT_LIMIT = 5;

    /**
     * Owner/operator check-in page: camera scan + manual name search + live attended list.
     * Scoped to the logged-in owner's event.
     */
    public function show(Request $request, string $event): View
    {
        $event = $this->ownedEvent($request, $event);
        $query = trim((string) $request->query('q', ''));

        return view('checkin.show', [
            'event' => $event,
            'query' => $query,
            'results' => $query === '' ? collect() : $this->search($event, $query),
            'checkedIn' => $event->checkIns()->count(),
            'total' => $event->guests()->count(),
            'recent' => $this->recent($event),
        ]);
    }

    /**
     * Mark a guest present by QR payload (invitation_code) or guest id (manual search).
     * Idempotent: a repeat scan returns the existing row and its original time.
     */
    public function store(Request $request, string $event)
    {
        $event = $this->ownedEvent($request, $event);

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:255', 'required_without:guest_id'],
            'guest_id' => ['nullable', 'integer', 'required_without:code'],
            'method' => ['nullable', 'in:qr,manual'],
        ]);

        $guest = isset($data['code'])
            ? $event->guests()->where('unique_code', $this->extractCode($data['code']))->first()
            : $event->guests()->find($data['guest_id']);

        if (! $guest) {
            // Generic message: never reveal whether a code exists on another event.
            return response()->json(['message' => 'QR tidak dikenali.'], 404);
        }

        $checkIn = $this->record($event, $guest, $data['method'] ?? (isset($data['code']) ? 'qr' : 'manual'));

        return response()->json([
            'status' => $checkIn->wasRecentlyCreated ? 'created' : 'already',
            'guest' => $guest->name,
            'time' => $checkIn->checked_in_at->format('H.i'),
            'attended' => $event->checkIns()->count(),
            'total' => $event->guests()->count(),
            'recent' => $this->recent($event),
        ]);
    }

    /** Light polling target for the attended counter + last five check-ins. */
    public function status(Request $request, string $event)
    {
        $event = $this->ownedEvent($request, $event);

        return response()->json([
            'attended' => $event->checkIns()->count(),
            'total' => $event->guests()->count(),
            'recent' => $this->recent($event),
        ]);
    }

    private function record(Event $event, Guest $guest, string $method): CheckIn
    {
        try {
            return DB::transaction(fn () => $event->checkIns()->firstOrCreate(
                ['guest_id' => $guest->id],
                ['method' => $method, 'checked_in_at' => now()]
            ));
        } catch (UniqueConstraintViolationException) {
            // Concurrent double-tap: the unique index rejected the loser; return the winner row.
            return $event->checkIns()->where('guest_id', $guest->id)->firstOrFail();
        }
    }

    private function search(Event $event, string $query)
    {
        return $event->guests()
            ->with(['rsvps', 'checkIns'])
            ->where('name', 'like', '%'.$query.'%')
            ->orderBy('name')
            ->limit(10)
            ->get();
    }

    private function recent(Event $event): array
    {
        return $event->checkIns()
            ->with('guest:id,name')
            ->latest('checked_in_at')
            ->limit(self::RECENT_LIMIT)
            ->get()
            ->map(fn (CheckIn $checkIn) => [
                'name' => $checkIn->guest->name,
                'time' => $checkIn->checked_in_at->format('H.i'),
            ])
            ->all();
    }

    /** Accept a raw code, or a whole invitation URL carrying ?code=XXXX. */
    private function extractCode(string $value): string
    {
        $value = trim($value);

        return preg_match('/[?&]code=([^&\s]+)/', $value, $matches) ? urldecode($matches[1]) : $value;
    }

    private function ownedEvent(Request $request, string $event): Event
    {
        // Operator isolation: another owner's event -> 404.
        return $request->user()->events()->findOrFail($event);
    }
}
