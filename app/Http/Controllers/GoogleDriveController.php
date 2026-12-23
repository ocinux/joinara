<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\StorageConnection;
use App\Services\GoogleDriveException;
use App\Services\GoogleDriveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class GoogleDriveController extends Controller
{
    public function redirect(Request $request, GoogleDriveService $drive): RedirectResponse
    {
        $event = $request->filled('event') ? $request->user()->events()->findOrFail($request->query('event')) : null;

        if (! $drive->configured()) {
            return $this->back($event, 'Google Drive belum dikonfigurasi di server.');
        }

        $state = Str::random(48);
        $verifier = Str::random(64);
        $request->session()->put([
            'google_oauth_state' => $state,
            'google_oauth_verifier' => $verifier,
            'google_oauth_return_event' => $event?->id,
        ]);

        return redirect()->away($drive->authorizationUrl($state, $verifier));
    }

    public function callback(Request $request, GoogleDriveService $drive): RedirectResponse
    {
        $storedState = $request->session()->pull('google_oauth_state');
        $verifier = $request->session()->pull('google_oauth_verifier');
        $eventId = $request->session()->pull('google_oauth_return_event');
        $event = $eventId ? $request->user()->events()->find($eventId) : null;

        $code = $request->query('code');
        if ($request->filled('error') || ! is_string($code) || $code === '') {
            return $this->back($event, 'Otorisasi Google dibatalkan.');
        }

        $state = $request->query('state');
        if (! is_string($storedState) || ! is_string($state) || ! hash_equals($storedState, $state)) {
            return $this->back($event, 'Sesi otorisasi tidak valid. Coba hubungkan ulang.');
        }

        if (! is_string($verifier) || $verifier === '') {
            return $this->back($event, 'Sesi otorisasi tidak valid. Coba hubungkan ulang.');
        }

        try {
            $tokens = $drive->exchangeCode($code, $verifier);
        } catch (GoogleDriveException $e) {
            return $this->back($event, $e->getMessage());
        }

        $existing = $request->user()->storageConnection()->first();
        $refreshToken = $tokens['refresh_token'] ?? null;
        if (! is_string($refreshToken) || $refreshToken === '') {
            try {
                $refreshToken = $existing?->refresh_token;
            } catch (Throwable) {
                $refreshToken = null;
            }
        }
        if (! is_string($refreshToken) || $refreshToken === '') {
            return $this->back($event, 'Google tidak mengirim izin penyimpanan. Coba hubungkan ulang.');
        }

        $accessToken = $tokens['access_token'];
        $request->user()->storageConnection()->updateOrCreate(['owner_id' => $request->user()->id], [
            'google_email' => $drive->accountEmail($accessToken),
            'folder_id' => config('services.google_drive.folder_id'),
            'refresh_token' => $refreshToken,
            'scopes' => is_string($tokens['scope'] ?? null) ? $tokens['scope'] : GoogleDriveService::SCOPES,
            'status' => 'connected',
            'connected_at' => now(),
        ]);

        return $this->back($event, 'Google Drive terhubung.', true);
    }

    public function testUpload(Request $request, GoogleDriveService $drive): RedirectResponse
    {
        $event = $request->filled('event') ? $request->user()->events()->find($request->input('event')) : null;
        $connection = $request->user()->storageConnection()->first();

        if (! $connection || $connection->status !== 'connected') {
            return $this->back($event, 'Google Drive belum terhubung.');
        }
        if (! $drive->configured()) {
            return $this->back($event, 'Google Drive belum dikonfigurasi di server.');
        }

        try {
            $fileId = $drive->uploadTestFile($connection);
            $connection->update(['last_synced_at' => now()]);

            return $this->back($event, 'Tes upload berhasil. File uji dibuat di Google Drive (ID: '.$fileId.').', true);
        } catch (GoogleDriveException $e) {
            return $this->back($event, 'Tes upload gagal: '.$e->getMessage());
        } catch (Throwable) {
            return $this->back($event, 'Tes upload gagal karena kesalahan tidak terduga.');
        }
    }

    public function disconnect(Request $request, GoogleDriveService $drive): RedirectResponse
    {
        $event = $request->filled('event') ? $request->user()->events()->find($request->input('event')) : null;
        $connection = $request->user()->storageConnection()->first();

        if ($connection) {
            $drive->revoke($connection);
            DB::transaction(function () use ($request, $connection) {
                $request->user()->events()->where('storage_provider', 'google-drive')->update(['storage_provider' => 'local']);
                $connection->delete();
            });
        }

        return $this->back($event, 'Google Drive diputuskan. File yang sudah ada di Drive tidak dihapus.', true);
    }

    private function back(?Event $event, string $message, bool $success = false): RedirectResponse
    {
        $target = $event ? redirect()->route('events.storage', $event) : redirect()->route('dashboard');

        return $success ? $target->with('status', $message) : $target->with('error', $message);
    }
}
