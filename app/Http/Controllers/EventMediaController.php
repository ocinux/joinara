<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Media;
use App\Services\GoogleDriveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class EventMediaController extends Controller
{
    private const STATUSES = ['pending', 'approved', 'rejected'];

    public function __construct(private GoogleDriveService $drive)
    {
    }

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
        $event = $this->ownedEvent($request, $event);
        $item = $event->media()->findOrFail($media);
        $redirect = redirect()->route('media.index', $event);

        if ($item->status !== 'approved') {
            $item->update(['status' => 'approved']);
        }

        if ($event->storage_provider !== 'google-drive' || $item->drive_file_id) {
            return $redirect->with('status', 'Foto disetujui.');
        }

        $connection = $event->owner?->storageConnection()->first();
        if (! $connection || $connection->status !== 'connected' || ! $this->drive->configured()) {
            return $redirect
                ->with('status', 'Foto disetujui.')
                ->with('error', 'Foto tetap tersimpan lokal karena Google Drive belum tersedia.');
        }

        try {
            $fileId = $this->drive->uploadApproved($event, $connection, $item);
            $item->update(['drive_file_id' => $fileId]);
            $connection->update(['last_synced_at' => now()]);

            return $redirect->with('status', 'Foto disetujui dan diunggah ke Google Drive.');
        } catch (Throwable $e) {
            Log::warning('google_drive.upload_failed', [
                'event_id' => $event->id,
                'media_id' => $item->id,
                'error' => class_basename($e),
            ]);

            return $redirect
                ->with('status', 'Foto disetujui.')
                ->with('error', 'Foto tetap tersimpan lokal karena Google Drive gagal diunggah.');
        }
    }

    public function reject(Request $request, string $event, string $media): RedirectResponse
    {
        $event = $this->ownedEvent($request, $event);
        $item = $event->media()->findOrFail($media);

        if ($item->drive_file_id) {
            $error = $this->deleteDriveCopy($event, $item);
            if ($error) {
                return redirect()->route('media.index', $event)->with('error', $error);
            }
            $item->update(['drive_file_id' => null]);
        }

        if ($item->status !== 'rejected') {
            $item->update(['status' => 'rejected']);
        }

        return redirect()->route('media.index', $event)->with('status', 'Foto ditolak.');
    }

    /** Remove both copies safely; if Drive fails, keep local row/file so nothing is orphaned. */
    public function destroy(Request $request, string $event, string $media): RedirectResponse
    {
        $event = $this->ownedEvent($request, $event);
        $item = $event->media()->findOrFail($media);

        if ($item->drive_file_id) {
            $error = $this->deleteDriveCopy($event, $item);
            if ($error) {
                return redirect()->route('media.index', $event)->with('error', $error);
            }
        }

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

    private function deleteDriveCopy(Event $event, Media $item): ?string
    {
        $connection = $event->owner?->storageConnection()->first();
        if (! $connection || $connection->status !== 'connected' || ! $this->drive->configured()) {
            return 'Foto belum dihapus karena Google Drive tidak terhubung. Hubungkan kembali Drive lalu coba hapus lagi.';
        }

        try {
            $this->drive->deleteFile($connection, $item->drive_file_id);

            return null;
        } catch (Throwable $e) {
            Log::warning('google_drive.delete_failed', [
                'event_id' => $event->id,
                'media_id' => $item->id,
                'error' => class_basename($e),
            ]);

            return 'Foto belum dihapus karena salinan Google Drive gagal dihapus. Coba lagi setelah koneksi Drive sehat.';
        }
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
