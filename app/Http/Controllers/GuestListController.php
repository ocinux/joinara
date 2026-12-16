<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Guest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GuestListController extends Controller
{
    private const FILTERS = ['semua', 'hadir', 'tidak', 'belum'];

    private const STATUS_LABEL = [
        'hadir' => 'Hadir',
        'tidak' => 'Tidak hadir',
        'belum' => 'Belum konfirmasi',
    ];

    public function index(Request $request, string $event): View
    {
        $event = $this->ownedEvent($request, $event);
        $filter = $request->query('status');
        $filter = in_array($filter, self::FILTERS, true) ? $filter : 'semua';

        $guests = $event->guests()->with('rsvps')->orderBy('name')->get();
        $attending = $guests->filter(fn (Guest $g) => $this->status($g) === 'hadir');

        return view('guests.index', [
            'event' => $event,
            'filter' => $filter,
            'guests' => $guests->filter(fn (Guest $g) => $filter === 'semua' || $this->status($g) === $filter),
            'stats' => [
                'hadir' => $attending->count(),
                'headcount' => $attending->sum(fn (Guest $g) => $this->partySize($g) ?? 0),
                'tidak' => $guests->filter(fn (Guest $g) => $this->status($g) === 'tidak')->count(),
                'belum' => $guests->filter(fn (Guest $g) => $this->status($g) === 'belum')->count(),
                'total' => $guests->count(),
            ],
            'suggestedCode' => $this->suggestCode(),
            'addedGuestId' => session('added_guest_id'),
        ]);
    }

    public function store(Request $request, string $event): RedirectResponse
    {
        $event = $this->ownedEvent($request, $event);

        $data = $request->validate([
            'guest_name' => ['required', 'string', 'max:100'],
            'invitation_code' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{6,32}$/', 'unique:guests,unique_code'],
        ], [
            'invitation_code.unique' => 'Kode sudah dipakai, gunakan kode lain.',
            'invitation_code.regex' => 'Kode 6-32 karakter: huruf, angka, atau tanda hubung.',
        ]);

        $guest = $event->guests()->create([
            'name' => trim($data['guest_name']),
            'unique_code' => $data['invitation_code'],
        ]);

        return redirect()
            ->route('guests.index', $event)
            ->with('status', 'Tamu berhasil ditambahkan.')
            ->with('added_guest_id', $guest->id);
    }

    public function destroy(Request $request, string $event, string $guest): RedirectResponse
    {
        $event = $this->ownedEvent($request, $event);
        $event->guests()->findOrFail($guest)->delete();

        return redirect()->route('guests.index', $event)->with('status', 'Tamu dihapus.');
    }

    /** Rename a guest and/or fix its personal code (issue #6: edit tamu manual). */
    public function update(Request $request, string $event, string $guest): RedirectResponse
    {
        $event = $this->ownedEvent($request, $event);
        $target = $event->guests()->findOrFail($guest);

        $data = $request->validate([
            'guest_name' => ['required', 'string', 'max:100'],
            'invitation_code' => [
                'required', 'string', 'regex:/^[A-Za-z0-9-]{6,32}$/',
                Rule::unique('guests', 'unique_code')->ignore($target->id),
            ],
        ], [
            'invitation_code.unique' => 'Kode sudah dipakai, gunakan kode lain.',
            'invitation_code.regex' => 'Kode 6-32 karakter: huruf, angka, atau tanda hubung.',
        ]);

        $target->update([
            'name' => trim($data['guest_name']),
            'unique_code' => $data['invitation_code'],
        ]);

        return redirect()->route('guests.index', $event)->with('status', 'Tamu diperbarui.');
    }

    /** CSV mirrors the dashboard: every guest of this event, Indonesian status labels. */
    public function export(Request $request, string $event): StreamedResponse
    {
        $event = $this->ownedEvent($request, $event);
        $guests = $event->guests()->with('rsvps')->orderBy('name')->get();
        $filename = 'tamu-'.(Str::slug($event->name) ?: 'event').'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($guests) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM: Excel Indonesia opens UTF-8 cleanly.
            fputcsv($out, ['nama', 'kode_undangan', 'status', 'jumlah_tamu', 'pesan', 'waktu_konfirmasi']);

            foreach ($guests as $guest) {
                $rsvp = $guest->rsvps->first();
                fputcsv($out, [
                    $this->csvCell($guest->name),
                    $this->csvCell($guest->unique_code),
                    self::STATUS_LABEL[$this->status($guest)],
                    $this->partySize($guest) ?? '',
                    $this->csvCell($rsvp?->message),
                    $rsvp?->updated_at?->toDateTimeString(),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * CSV injection guard (OWASP): a cell starting with = + - @ (or tab/CR) can be evaluated
     * as a formula by spreadsheet apps. Prefix with a single quote so the value stays readable
     * as text. Display in the dashboard is untouched; only the export is neutralised.
     */
    private function csvCell(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$value
            : $value;
    }

    private function ownedEvent(Request $request, string $event): Event
    {
        // Isolasi per owner: event milik orang lain -> 404, bukan 403 yang membocorkan keberadaan.
        return $request->user()->events()->findOrFail($event);
    }

    private function status(Guest $guest): string
    {
        return match ($guest->rsvps->first()?->status) {
            'attending' => 'hadir',
            'declined' => 'tidak',
            default => 'belum',
        };
    }

    private function partySize(Guest $guest): ?int
    {
        $rsvp = $guest->rsvps->first();

        return $rsvp?->status === 'attending' ? ((int) $rsvp->plus_ones) + 1 : null;
    }

    /** Short human-friendly code, e.g. X7K2-9FQZ. */
    private function suggestCode(): string
    {
        do {
            $code = strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4));
        } while (Guest::where('unique_code', $code)->exists());

        return $code;
    }
}
