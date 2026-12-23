<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Media;
use App\Models\StorageConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GoogleDriveStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config([
            'services.google_drive.client_id' => 'test-client-id',
            'services.google_drive.client_secret' => 'test-client-secret',
            'services.google_drive.redirect_uri' => 'http://localhost:8000/auth/google/callback',
            'services.google_drive.folder_id' => 'folder-test',
        ]);
    }

    private function connection(User $owner, string $refreshToken = 'refresh-test'): StorageConnection
    {
        return $owner->storageConnection()->create([
            'google_email' => 'owner@example.com',
            'folder_id' => 'folder-test',
            'refresh_token' => $refreshToken,
            'status' => 'connected',
        ]);
    }

    private function driveEvent(User $owner, string $provider = 'google-drive'): Event
    {
        return $owner->events()->create([
            'name' => 'Drive Event',
            'starts_at' => '2027-02-14 10:00:00',
            'storage_provider' => $provider,
        ]);
    }

    public function test_storage_selection_requires_connected_drive(): void
    {
        $owner = User::factory()->create();
        $event = $this->driveEvent($owner, 'local');

        $this->actingAs($owner)->patch("/events/{$event->id}/storage", ['storage_provider' => 'google-drive'])
            ->assertSessionHasErrors('storage_provider');
        $this->assertSame('local', $event->fresh()->storage_provider);

        $this->connection($owner);

        $this->actingAs($owner)->patch("/events/{$event->id}/storage", ['storage_provider' => 'google-drive'])
            ->assertRedirect(route('events.storage', $event))
            ->assertSessionHasNoErrors();
        $this->assertSame('google-drive', $event->fresh()->storage_provider);
    }

    public function test_storage_page_shows_connect_and_connected_states(): void
    {
        $owner = User::factory()->create();
        $event = $this->driveEvent($owner, 'local');

        $this->actingAs($owner)->get("/events/{$event->id}/storage")
            ->assertOk()
            ->assertSee('Google Drive belum terhubung')
            ->assertSee(route('google.drive.redirect', ['event' => $event->id]), false)
            ->assertSee('name="_token"', false);

        $this->connection($owner);

        $this->actingAs($owner)->get("/events/{$event->id}/storage")
            ->assertOk()
            ->assertSee('Google Drive terhubung')
            ->assertSee('owner@example.com')
            ->assertSee('folder-test')
            ->assertSee('Tes upload file kecil')
            ->assertSee('Putuskan Google Drive');
    }

    public function test_test_upload_creates_non_sensitive_file_in_configured_folder(): void
    {
        $owner = User::factory()->create();
        $connection = $this->connection($owner);
        $event = $this->driveEvent($owner, 'local');
        $uploadBody = '';

        Http::fake(function (Request $request) use (&$uploadBody) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'test-access-token']);
            }
            if (str_contains($request->url(), 'googleapis.com/upload/drive/v3/files')) {
                $uploadBody = $request->body();

                return Http::response(['id' => 'test-file-123']);
            }

            return Http::response([], 404);
        });

        $this->actingAs($owner)->post('/auth/google/test-upload', ['event' => $event->id])
            ->assertRedirect(route('events.storage', $event))
            ->assertSessionHas('status', 'Tes upload berhasil. File uji dibuat di Google Drive (ID: test-file-123).');

        $this->assertStringContainsString('"name":"joinara-test-', $uploadBody);
        $this->assertStringContainsString('"parents":["folder-test"]', $uploadBody);
        $this->assertStringContainsString('"appProperties":{"joinara_test":"connection-check"}', $uploadBody);
        $this->assertStringContainsString('Joinara Google Drive connection test.', $uploadBody);
        $this->assertStringContainsString('Non-sensitive test file. Safe to delete.', $uploadBody);
        $this->assertNotNull($connection->fresh()->last_synced_at);
    }

    public function test_test_upload_requires_connected_owner(): void
    {
        $owner = User::factory()->create();
        $event = $this->driveEvent($owner, 'local');
        Http::fake();

        $this->actingAs($owner)->post('/auth/google/test-upload', ['event' => $event->id])
            ->assertRedirect(route('events.storage', $event))
            ->assertSessionHas('error', 'Google Drive belum terhubung.');
        Http::assertNothingSent();
    }

    public function test_test_upload_failure_shows_error_without_claiming_success(): void
    {
        $owner = User::factory()->create();
        $event = $this->driveEvent($owner, 'local');
        $this->connection($owner);
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'test-access-token']);
            }

            return Http::response(['error' => 'backendError'], 500);
        });

        $this->actingAs($owner)->post('/auth/google/test-upload', ['event' => $event->id])
            ->assertRedirect(route('events.storage', $event))
            ->assertSessionHas('error', 'Tes upload gagal: Google Drive gagal menyimpan file.');
    }

    public function test_guest_upload_to_drive_uses_configured_folder_and_records_file_id(): void
    {
        $owner = User::factory()->create();
        $connection = $this->connection($owner);
        $event = $this->driveEvent($owner);
        $uploadBody = '';
        $uploadAuth = '';
        $uploadContentType = '';
        $refreshForm = [];

        Http::fake(function (Request $request) use (&$uploadBody, &$uploadAuth, &$uploadContentType, &$refreshForm) {
            if (str_ends_with($request->url(), '/token')) {
                parse_str($request->body(), $refreshForm);

                return Http::response(['access_token' => 'drive-access-token', 'expires_in' => 3600]);
            }
            if (str_contains($request->url(), 'googleapis.com/upload/drive/v3/files')) {
                $uploadBody = $request->body();
                $uploadAuth = $request->header('Authorization')[0] ?? '';
                $uploadContentType = $request->header('Content-Type')[0] ?? '';

                return Http::response(['id' => 'drive-file-123', 'name' => 'event.jpg']);
            }

            return Http::response([], 404);
        });

        $response = $this->post('/u/'.$event->invitation_token.'/photos', [
            'photo' => UploadedFile::fake()->image('momen.jpg'),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Foto terkirim dan menunggu persetujuan pemilik acara.');
        $response->assertSessionHasNoErrors();

        $media = Media::query()->sole();
        $this->assertSame('drive-file-123', $media->drive_file_id);
        $this->assertSame($event->id, $media->event_id);
        Storage::disk('local')->assertExists($media->path);
        $this->assertNotNull($connection->fresh()->last_synced_at);

        $this->assertSame('refresh_token', $refreshForm['grant_type']);
        $this->assertSame('refresh-test', $refreshForm['refresh_token']);
        $this->assertSame('Bearer drive-access-token', $uploadAuth);
        $this->assertStringContainsString('multipart/related; boundary=', $uploadContentType);
        $this->assertStringContainsString('"parents":["folder-test"]', $uploadBody);
        $uploadKey = pathinfo($media->path, PATHINFO_FILENAME);
        $this->assertStringContainsString('"joinara_upload_key":"'.$uploadKey.'"', $uploadBody);
        $this->assertStringContainsString('"joinara_event_id":"'.$event->id.'"', $uploadBody);
        $this->assertStringContainsString('"name":"event-'.$event->id.'-', $uploadBody);
        $this->assertStringContainsString('Content-Type: image/', $uploadBody);
    }

    public function test_drive_upload_failure_keeps_local_copy_and_shows_fallback(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'drive-access-token']);
            }

            return Http::response(['error' => 'backendError'], 500);
        });

        $response = $this->post('/u/'.$event->invitation_token.'/photos', [
            'photo' => UploadedFile::fake()->image('momen.jpg'),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Foto terkirim dan menunggu persetujuan pemilik acara. Google Drive belum tersedia, jadi file disimpan di penyimpanan lokal.');
        $media = Media::query()->sole();
        $this->assertNull($media->drive_file_id);
        Storage::disk('local')->assertExists($media->path);
    }

    public function test_revoked_token_marks_connection_revoked_and_upload_falls_back_local(): void
    {
        $owner = User::factory()->create();
        $connection = $this->connection($owner);
        $event = $this->driveEvent($owner);

        Http::fake([ 'https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400) ]);

        $this->post('/u/'.$event->invitation_token.'/photos', [
            'photo' => UploadedFile::fake()->image('momen.jpg'),
        ])->assertSessionHas('status', 'Foto terkirim dan menunggu persetujuan pemilik acara. Google Drive belum tersedia, jadi file disimpan di penyimpanan lokal.');

        $media = Media::query()->sole();
        $this->assertNull($media->drive_file_id);
        Storage::disk('local')->assertExists($media->path);
        $connection->refresh();
        $this->assertSame('revoked', $connection->status);
        $this->assertNull($connection->refresh_token);
    }

    public function test_local_event_upload_never_calls_google(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner, 'local');
        Http::fake();

        $this->post('/u/'.$event->invitation_token.'/photos', [
            'photo' => UploadedFile::fake()->image('momen.jpg'),
        ])->assertSessionHas('status', 'Foto terkirim dan menunggu persetujuan pemilik acara.');

        $this->assertNull(Media::query()->sole()->drive_file_id);
        Http::assertNothingSent();
    }
}
