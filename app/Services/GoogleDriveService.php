<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Media;
use App\Models\StorageConnection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GoogleDriveService
{
    public const DRIVE_SCOPE = 'https://www.googleapis.com/auth/drive.file';

    public const SCOPES = 'openid email '.self::DRIVE_SCOPE;

    private const AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    private const UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files';

    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';

    public function configured(): bool
    {
        return filled(config('services.google_drive.client_id'))
            && filled(config('services.google_drive.client_secret'))
            && filled(config('services.google_drive.redirect_uri'))
            && filled(config('services.google_drive.folder_id'));
    }

    public function authorizationUrl(string $state, string $verifier): string
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => config('services.google_drive.client_id'),
            'redirect_uri' => config('services.google_drive.redirect_uri'),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array<string, mixed> */
    public function exchangeCode(string $code, string $verifier): array
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(15)->post(self::TOKEN_URL, [
                'code' => $code,
                'client_id' => config('services.google_drive.client_id'),
                'client_secret' => config('services.google_drive.client_secret'),
                'redirect_uri' => config('services.google_drive.redirect_uri'),
                'grant_type' => 'authorization_code',
                'code_verifier' => $verifier,
            ]);
        } catch (Throwable $e) {
            Log::warning('google_drive.token_exchange_failed', ['reason' => 'network']);
            throw new GoogleDriveException('Google Drive tidak dapat dihubungi. Coba lagi.', 0, $e);
        }

        if ($response->failed() || ! is_string($response->json('access_token')) || $response->json('access_token') === '') {
            Log::warning('google_drive.token_exchange_failed', ['status' => $response->status()]);
            throw new GoogleDriveException('Google menolak otorisasi. Coba hubungkan ulang.');
        }

        return $response->json();
    }

    public function accountEmail(string $accessToken): ?string
    {
        try {
            $response = Http::withToken($accessToken)->acceptJson()->timeout(10)->get(self::USERINFO_URL);
            $email = $response->json('email');

            return $response->successful() && is_string($email) && $email !== '' ? $email : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function upload(Event $event, StorageConnection $connection, string $localPath, string $filename, string $mime, string $uploadKey): string
    {
        $accessToken = $this->accessToken($connection);
        $contents = Storage::disk('local')->get($localPath);
        if ($contents === null) {
            throw new GoogleDriveException('File lokal untuk Google Drive tidak ditemukan.');
        }

        $metadata = [
            'name' => $filename,
            'mimeType' => $mime,
            'parents' => [$this->folderId($connection)],
            'appProperties' => [
                'joinara_event_id' => (string) $event->id,
                'joinara_upload_key' => $uploadKey,
            ],
        ];

        return $this->sendFile($accessToken, ['event_id' => $event->id], $metadata, $contents, $mime);
    }

    /** Only approved media may be copied to Drive; pending/rejected photos stay local. */
    public function uploadApproved(Event $event, StorageConnection $connection, Media $media): string
    {
        if ($media->status !== 'approved' || (int) $media->event_id !== (int) $event->id) {
            throw new GoogleDriveException('Hanya foto yang disetujui yang boleh diunggah ke Google Drive.');
        }

        $uploadKey = $this->uploadKey($media);
        $extension = strtolower(pathinfo($media->path, PATHINFO_EXTENSION) ?: 'jpg');
        $mime = match ($extension) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        // A previous attempt may have created the remote file before its response
        // arrived. Reuse that copy instead of creating a duplicate on retry.
        $existing = $this->findUploadedFileIds($event, $connection, $uploadKey);
        if ($existing !== []) {
            return $existing[0];
        }

        try {
            return $this->upload(
                $event,
                $connection,
                $media->path,
                'event-'.$event->id.'-'.$uploadKey.'.'.$extension,
                $mime,
                $uploadKey
            );
        } catch (Throwable $e) {
            // The create request was ambiguous (for example a timeout after Drive
            // committed). Reconcile by appProperties before reporting failure.
            try {
                $reconciled = $this->findUploadedFileIds($event, $connection, $uploadKey);
                if ($reconciled !== []) {
                    return $reconciled[0];
                }
            } catch (Throwable) {
                Log::warning('google_drive.reconcile_failed', [
                    'event_id' => $event->id,
                    'media_id' => $media->id,
                    'reason' => 'upload_failure',
                ]);
            }

            throw $e;
        }
    }

    /** Delete every Drive copy for this media; no stored ID means the create may have timed out. */
    public function deleteMediaCopies(Event $event, StorageConnection $connection, Media $media): void
    {
        $storedId = trim((string) $media->drive_file_id);
        $fileIds = $storedId !== ''
            ? [$storedId]
            : $this->findUploadedFileIds($event, $connection, $this->uploadKey($media));

        foreach (array_unique($fileIds) as $fileId) {
            $this->deleteFile($connection, $fileId);
        }
    }

    /**
     * Find remote files created by this app for one media upload key.
     * appProperties are private to the OAuth client and stable across retries.
     *
     * @return list<string>
     */
    public function findUploadedFileIds(Event $event, StorageConnection $connection, string $uploadKey): array
    {
        $accessToken = $this->accessToken($connection);
        $folderId = $this->folderId($connection);
        $q = sprintf(
            "trashed = false and '%s' in parents and appProperties has { key='joinara_event_id' and value='%s' } and appProperties has { key='joinara_upload_key' and value='%s' }",
            $this->escapeDriveQuery($folderId),
            $this->escapeDriveQuery((string) $event->id),
            $this->escapeDriveQuery($uploadKey)
        );

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(20)
                ->get(self::FILES_URL, [
                    'q' => $q,
                    'spaces' => 'drive',
                    'pageSize' => 100,
                    'fields' => 'files(id,name)',
                ]);
        } catch (Throwable $e) {
            Log::warning('google_drive.reconcile_failed', [
                'event_id' => $event->id,
                'owner_id' => $connection->owner_id,
                'reason' => 'network',
            ]);
            throw new GoogleDriveException('Google Drive tidak dapat dihubungi.', 0, $e);
        }

        if ($response->failed()) {
            Log::warning('google_drive.reconcile_failed', [
                'event_id' => $event->id,
                'owner_id' => $connection->owner_id,
                'status' => $response->status(),
            ]);
            throw new GoogleDriveException('Google Drive gagal memeriksa salinan file.');
        }

        $ids = [];
        foreach ((array) $response->json('files', []) as $file) {
            $id = is_array($file) ? ($file['id'] ?? null) : null;
            if (is_string($id) && trim($id) !== '') {
                $ids[] = trim($id);
            }
        }

        return array_values(array_unique($ids));
    }

    public function deleteFile(StorageConnection $connection, string $driveFileId): void
    {
        $driveFileId = trim($driveFileId);
        if ($driveFileId === '' || str_contains($driveFileId, '/') || str_contains($driveFileId, '..')) {
            throw new GoogleDriveException('ID file Google Drive tidak valid.');
        }

        $accessToken = $this->accessToken($connection);
        $url = self::FILES_URL.'/'.rawurlencode($driveFileId);

        try {
            $response = Http::withToken($accessToken)->acceptJson()->timeout(20)->delete($url);
        } catch (Throwable $e) {
            Log::warning('google_drive.delete_failed', ['owner_id' => $connection->owner_id, 'reason' => 'network']);
            throw new GoogleDriveException('Google Drive tidak dapat dihubungi.', 0, $e);
        }

        // Already gone from Drive means the local copy can be cleaned up safely.
        if ($response->status() === 404 || $response->successful()) {
            return;
        }

        Log::warning('google_drive.delete_failed', ['owner_id' => $connection->owner_id, 'status' => $response->status()]);
        throw new GoogleDriveException('Google Drive gagal menghapus file.');
    }

    /** Non-sensitive connection check: creates a small text file in the configured folder. */
    public function uploadTestFile(StorageConnection $connection): string
    {
        $accessToken = $this->accessToken($connection);
        $filename = 'joinara-test-'.now()->utc()->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.txt';
        $contents = "Joinara Google Drive connection test.\nTimestamp: ".now()->toIso8601String()."\nNon-sensitive test file. Safe to delete.\n";
        $metadata = [
            'name' => $filename,
            'mimeType' => 'text/plain',
            'parents' => [$this->folderId($connection)],
            'appProperties' => ['joinara_test' => 'connection-check'],
        ];

        return $this->sendFile($accessToken, ['owner_id' => $connection->owner_id], $metadata, $contents, 'text/plain');
    }

    private function uploadKey(Media $media): string
    {
        return pathinfo($media->path, PATHINFO_FILENAME);
    }

    private function escapeDriveQuery(string $value): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
    }

    private function folderId(StorageConnection $connection): string
    {
        $folderId = $connection->folder_id ?: config('services.google_drive.folder_id');
        if (! is_string($folderId) || $folderId === '') {
            throw new GoogleDriveException('Folder Google Drive belum dikonfigurasi.');
        }

        return $folderId;
    }

    private function sendFile(string $accessToken, array $logContext, array $metadata, string $contents, string $mime): string
    {
        $boundary = 'joinara'.bin2hex(random_bytes(12));
        $metadataJson = json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $body = "--{$boundary}\r\n"
            ."Content-Type: application/json; charset=UTF-8\r\n\r\n"
            .$metadataJson."\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: {$mime}\r\n\r\n"
            .$contents."\r\n"
            ."--{$boundary}--\r\n";

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(45)
                ->withBody($body, 'multipart/related; boundary='.$boundary)
                ->post(self::UPLOAD_URL.'?uploadType=multipart&fields=id,name,parents');
        } catch (Throwable $e) {
            Log::warning('google_drive.upload_failed', $logContext + ['reason' => 'network']);
            throw new GoogleDriveException('Google Drive tidak dapat dihubungi.', 0, $e);
        }

        $fileId = $response->json('id');
        if ($response->failed() || ! is_string($fileId) || $fileId === '') {
            Log::warning('google_drive.upload_failed', $logContext + ['status' => $response->status()]);
            throw new GoogleDriveException('Google Drive gagal menyimpan file.');
        }

        return $fileId;
    }

    public function revoke(StorageConnection $connection): void
    {
        try {
            $refreshToken = $connection->refresh_token;
            if ($refreshToken) {
                Http::asForm()->timeout(10)->post(self::REVOKE_URL, ['token' => $refreshToken]);
            }
        } catch (Throwable) {
            Log::warning('google_drive.revoke_failed', ['owner_id' => $connection->owner_id]);
        }
    }

    private function accessToken(StorageConnection $connection): string
    {
        if ($connection->status !== 'connected') {
            throw new GoogleDriveException('Akses Google Drive berakhir. Hubungkan kembali.');
        }

        try {
            $refreshToken = $connection->refresh_token;
        } catch (Throwable $e) {
            $connection->update(['status' => 'revoked', 'refresh_token' => null]);
            throw new GoogleDriveException('Akses Google Drive berakhir. Hubungkan kembali.', 0, $e);
        }

        if (! $refreshToken) {
            throw new GoogleDriveException('Google Drive belum terhubung.');
        }

        try {
            $response = Http::asForm()->acceptJson()->timeout(15)->post(self::TOKEN_URL, [
                'refresh_token' => $refreshToken,
                'client_id' => config('services.google_drive.client_id'),
                'client_secret' => config('services.google_drive.client_secret'),
                'grant_type' => 'refresh_token',
            ]);
        } catch (Throwable $e) {
            throw new GoogleDriveException('Google Drive tidak dapat dihubungi.', 0, $e);
        }

        if ($response->failed()) {
            $revoked = $response->json('error') === 'invalid_grant';
            if ($revoked) {
                $connection->update(['status' => 'revoked', 'refresh_token' => null]);
            }
            Log::warning('google_drive.token_refresh_failed', [
                'owner_id' => $connection->owner_id,
                'status' => $response->status(),
                'revoked' => $revoked,
            ]);
            throw new GoogleDriveException($revoked
                ? 'Akses Google Drive berakhir. Hubungkan kembali.'
                : 'Google Drive gagal memberi akses.');
        }

        $accessToken = $response->json('access_token');
        if (! is_string($accessToken) || $accessToken === '') {
            throw new GoogleDriveException('Google Drive gagal memberi akses.');
        }

        return $accessToken;
    }
}
