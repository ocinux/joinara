<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventMediaController extends Controller
{
    private const STATUSES = ['pending', 'approved', 'rejected'];

    /** Owner-only media queue for one event: all statuses, newest first. */
    public function index(Request $request, string $event): View
    {
        $event = $this->ownedEvent($request, $event);
        $filter = $request->query('status');
        $filter = in_array($filter, self::STATUSES, true) ? $filter : 'semua';

        $media = $event->media()->with('guest')->latest()->get();

        return view('media.index', [
            'event' => $event,
            'filter' => $filter,
            'media' => $filter === 'semua' ? $media : $media->where('status', $filter),
            'counts' => [
                'semua' => $media->count(),
                'pending' => $media->where('status', 'pending')->count(),
                'approved' => $media->where('status', 'approved')->count(),
                'rejected' => $media->where('status', 'rejected')->count(),
            ],
        ]);
    }

    public function approve(Request $request, string $event, string $media): RedirectResponse
    {
        return $this->setStatus($request, $event, $media, 'approved', 'Foto disetujui.');
    }

    public function reject(Request $request, string $event, string $media): RedirectResponse
    {
        return $this->setStatus($request, $event, $media, 'rejected', 'Foto ditolak.');
    }

    /** Remove the row and the private file. Path is validated before touching the disk. */
    public function destroy(Request $request, string $event, string $media): RedirectResponse
    {
        $event = $this->ownedEvent($request, $event);
        $item = $event->media()->findOrFail($media);

        $this->deleteFile($item, $event);
        $item->delete();

        return redirect()
            ->route('media.index', $event)
            ->with('status', 'Foto dihapus.');
    }

    /** Owner-only inline preview; pending media is never served publicly. */
    public function show(Request $request, string $event, string $media): StreamedResponse
    {
        $event = $this->ownedEvent($request, $event);
        $item = $event->media()->findOrFail($media);

        abort_unless($this->isSafePath($item->path, $event), 404);
        abort_unless(Storage::disk('local')->exists($item->path), 404);

        // Private disk: no cache headers, no long-lived copies on shared proxies.
        return Storage::disk('local')->response($item->path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    private function setStatus(Request $request, string $event, string $media, string $status, string $message): RedirectResponse
    {
        $event = $this->ownedEvent($request, $event);
        $item = $event->media()->findOrFail($media);

        // Idempotent: re-approving an approved photo is a no-op, not an error.
        if ($item->status !== $status) {
            $item->update(['status' => $status]);
        }

        return redirect()->route('media.index', $event)->with('status', $message);
    }

    private function deleteFile(Media $item, Event $event): void
    {
        if (! $this->isSafePath($item->path, $event)) {
            return;
        }

        Storage::disk('local')->delete($item->path);
    }

    /**
     * Uploads always land in `media/event-{id}/...`. Anything else (traversal, other events,
     * absolute paths) is refused before a disk call so a bad row cannot delete foreign files.
     */
    private function isSafePath(string $path, Event $event): bool
    {
        $prefix = 'media/event-'.$event->id.'/';

        return str_starts_with($path, $prefix) && ! str_contains($path, '..');
    }

    private function ownedEvent(Request $request, string $event): Event
    {
        // Owner isolation: another owner's event -> 404.
        return $request->user()->events()->findOrFail($event);
    }
}
