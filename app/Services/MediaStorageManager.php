<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Media;
use App\Models\StorageConnection;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MediaStorageManager
{
    private const LOCK_TTL_SECONDS = 180;

    public function __construct(private GoogleDriveService $drive)
    {
    }

    /** Non-blocking event media lock; one photo upload/delete mutation at a time. */
    public function lock(Event $event): ?Lock
    {
        $lock = Cache::lock('joinara:event-media:'.$event->id, self::LOCK_TTL_SECONDS);

        return $lock->get() ? $lock : null;
    }

    public function driveConfigured(): bool
    {
        return $this->drive->configured();
    }

    public function uploadApproved(Event $event, StorageConnection $connection, Media $media): string
    {
        return $this->drive->uploadApproved($event, $connection, $media);
    }

    public function needsDriveCleanup(Event $event, Media $media): bool
    {
        if (filled($media->drive_file_id)) {
            return true;
        }

        // An approved Drive photo without an ID may be a timed-out create whose
        // remote copy is only discoverable by upload key.
        return $event->storage_provider === 'google-drive' && $media->status === 'approved';
    }

    /**
     * Remove Drive copies before touching local metadata.
     * Returns null on success, or 'disconnected' / 'failed' for the controller message.
     */
    public function deleteDriveCopies(Event $event, Media $media): ?string
    {
        if (! $this->needsDriveCleanup($event, $media)) {
            return null;
        }

        $connection = $event->owner?->storageConnection()->first();
        if (! $connection || $connection->status !== 'connected' || ! $this->drive->configured()) {
            return 'disconnected';
        }

        try {
            $this->drive->deleteMediaCopies($event, $connection, $media);

            return null;
        } catch (Throwable $e) {
            Log::warning('google_drive.delete_failed', [
                'event_id' => $event->id,
                'media_id' => $media->id,
                'error' => class_basename($e),
            ]);

            return 'failed';
        }
    }

    /** Returns false when a real local file refused deletion; missing/unsafe paths are safe. */
    public function deleteLocalFile(Event $event, Media $media): bool
    {
        if (! $this->isSafePath($media->path, $event)) {
            return true;
        }

        try {
            $disk = Storage::disk('local');
            if (! $disk->exists($media->path)) {
                return true;
            }

            if ($disk->delete($media->path)) {
                return true;
            }
        } catch (Throwable $e) {
            Log::warning('local_media.delete_failed', [
                'event_id' => $event->id,
                'media_id' => $media->id,
                'error' => class_basename($e),
            ]);

            return false;
        }

        Log::warning('local_media.delete_failed', [
            'event_id' => $event->id,
            'media_id' => $media->id,
            'reason' => 'storage_returned_false',
        ]);

        return false;
    }

    /**
     * Uploads always land in `media/event-{id}/...`. Anything else (traversal, other events,
     * absolute paths) is refused before a disk call so a bad row cannot delete foreign files.
     */
    public function isSafePath(string $path, Event $event): bool
    {
        $prefix = 'media/event-'.$event->id.'/';

        return str_starts_with($path, $prefix) && ! str_contains($path, '..');
    }
}
