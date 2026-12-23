<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Media;
use App\Services\MediaStorageManager;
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

    public function __construct(private MediaStorageManager $storage)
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
        $redirect = redirect()->route('media.index', $event);
        $lock = $this->storage->lock($event);
        if (! $lock) {
            return $redirect->with('error', 'Foto sedang diproses. Coba lagi sebentar.');
        }

        try {
            // Re-read inside the lock so a concurrent reject/delete is observed.
            $item = $event->media()->findOrFail($media);

            if ($item->status === 'rejected') {
                return $redirect->with('error', 'Foto sudah ditolak. Muat ulang halaman bila ingin mengubahnya.');
            }

            if ($item->status !== 'approved') {
                $item->update(['status' => 'approved']);
            }

            if ($event->storage_provider !== 'google-drive' || $item->drive_file_id) {
                return $redirect->with('status', 'Foto disetujui.');
            }

            $connection = $event->owner?->storageConnection()->first();
            if (! $connection || $connection->status !== 'connected' || ! $this->storage->driveConfigured()) {
                return $redirect
                    ->with('status', 'Foto disetujui.')
                    ->with('error', 'Foto tetap tersimpan lokal karena Google Drive belum tersedia.');
            }

            try {
                $fileId = $this->storage->uploadApproved($event, $connection, $item);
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
        } finally {
            $lock->release();
        }
    }

    public function reject(Request $request, string $event, string $media): RedirectResponse
    {
        $event = $this->ownedEvent($request, $event);
        $redirect = redirect()->route('media.index', $event);
        $lock = $this->storage->lock($event);
        if (! $lock) {
            return $redirect->with('error', 'Foto sedang diproses. Coba lagi sebentar.');
        }

        try {
            $item = $event->media()->findOrFail($media);
            $error = $this->deleteDriveCopies($event, $item);
            if ($error) {
                return $redirect->with('error', $error);
            }

            $updates = [];
            if ($item->drive_file_id) {
                $updates['drive_file_id'] = null;
            }
            if ($item->status !== 'rejected') {
                $updates['status'] = 'rejected';
            }
            if ($updates !== []) {
                $item->update($updates);
            }

            return $redirect->with('status', 'Foto ditolak.');
        } finally {
            $lock->release();
        }
    }

    /** Remove both copies safely; if Drive/local fails, keep local row/file so nothing is orphaned. */
    public function destroy(Request $request, string $event, string $media): RedirectResponse
    {
        $event = $this->ownedEvent($request, $event);
        $redirect = redirect()->route('media.index', $event);
        $lock = $this->storage->lock($event);
        if (! $lock) {
            return $redirect->with('error', 'Foto sedang diproses. Coba lagi sebentar.');
        }

        try {
            $item = $event->media()->findOrFail($media);
            $error = $this->deleteDriveCopies($event, $item);
            if ($error) {
                return $redirect->with('error', $error);
            }

            if (! $this->storage->deleteLocalFile($event, $item)) {
                return $redirect->with('error', 'Foto belum dihapus karena file lokal gagal dihapus. Coba lagi.');
            }

            $item->delete();

            return $redirect->with('status', 'Foto dihapus.');
        } finally {
            $lock->release();
        }
    }

    /** Owner-only inline preview; pending media is never served publicly. */
    public function show(Request $request, string $event, string $media): StreamedResponse
    {
        $event = $this->ownedEvent($request, $event);
        $item = $event->media()->findOrFail($media);

        abort_unless($this->storage->isSafePath($item->path, $event), 404);
        abort_unless(Storage::disk('local')->exists($item->path), 404);

        // Private disk: no cache headers, no long-lived copies on shared proxies.
        return Storage::disk('local')->response($item->path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    private function deleteDriveCopies(Event $event, Media $item): ?string
    {
        $failure = $this->storage->deleteDriveCopies($event, $item);
        if ($failure === null) {
            return null;
        }

        return $failure === 'disconnected'
            ? 'Foto belum dihapus karena Google Drive tidak terhubung. Hubungkan kembali Drive lalu coba hapus lagi.'
            : 'Foto belum dihapus karena salinan Google Drive gagal dihapus. Coba lagi setelah koneksi Drive sehat.';
    }

    private function ownedEvent(Request $request, string $event): Event
    {
        // Owner isolation: another owner's event -> 404.
        return $request->user()->events()->findOrFail($event);
    }
}
