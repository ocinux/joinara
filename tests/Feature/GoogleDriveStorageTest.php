<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Media;
use App\Models\StorageConnection;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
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

    private function media(Event $event, string $status = 'approved', ?string $driveFileId = null): Media
    {
        $path = 'media/event-'.$event->id.'/photo-'.uniqid().'.jpg';
        Storage::disk('local')->put($path, 'fake-image-bytes');

        return $event->media()->create([
            'path' => $path,
            'status' => $status,
            'drive_file_id' => $driveFileId,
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

    public function test_pending_guest_upload_stays_local_and_never_reaches_drive(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        Http::fake();

        $this->post('/u/'.$event->invitation_token.'/photos', [
            'photo' => UploadedFile::fake()->image('momen.jpg'),
        ])->assertRedirect()
            ->assertSessionHas('status', 'Foto terkirim dan menunggu persetujuan pemilik acara.')
            ->assertSessionHasNoErrors();

        $media = Media::query()->sole();
        $this->assertSame('pending', $media->status);
        $this->assertNull($media->drive_file_id);
        $this->assertSame($event->id, $media->event_id);
        Storage::disk('local')->assertExists($media->path);
        Http::assertNothingSent();
    }

    public function test_owner_approval_uploads_approved_photo_to_drive(): void
    {
        $owner = User::factory()->create();
        $connection = $this->connection($owner);
        $event = $this->driveEvent($owner);
        $this->post('/u/'.$event->invitation_token.'/photos', [
            'photo' => UploadedFile::fake()->image('momen.jpg'),
        ]);
        $media = Media::query()->sole();
        $uploadBody = '';
        $uploadAuth = '';
        $uploadContentType = '';
        $refreshForm = [];

        Http::fake(function (Request $request) use (&$uploadBody, &$uploadAuth, &$uploadContentType, &$refreshForm) {
            if (str_ends_with($request->url(), '/token')) {
                parse_str($request->body(), $refreshForm);

                return Http::response(['access_token' => 'drive-access-token', 'expires_in' => 3600]);
            }
            if ($request->method() === 'GET' && str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files?')) {
                return Http::response(['files' => []]);
            }
            if (str_contains($request->url(), 'googleapis.com/upload/drive/v3/files')) {
                $uploadBody = $request->body();
                $uploadAuth = $request->header('Authorization')[0] ?? '';
                $uploadContentType = $request->header('Content-Type')[0] ?? '';

                return Http::response(['id' => 'drive-file-123', 'name' => 'event.jpg']);
            }

            return Http::response([], 404);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertRedirect(route('media.index', $event))
            ->assertSessionHas('status', 'Foto disetujui dan diunggah ke Google Drive.');

        $media->refresh();
        $this->assertSame('approved', $media->status);
        $this->assertSame('drive-file-123', $media->drive_file_id);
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

    public function test_drive_upload_failure_on_approval_keeps_local_photo_and_reports_fallback(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $this->post('/u/'.$event->invitation_token.'/photos', [
            'photo' => UploadedFile::fake()->image('momen.jpg'),
        ]);
        $media = Media::query()->sole();

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'drive-access-token']);
            }

            return Http::response(['error' => 'backendError'], 500);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertRedirect(route('media.index', $event))
            ->assertSessionHas('status', 'Foto disetujui.')
            ->assertSessionHas('error', 'Foto tetap tersimpan lokal karena Google Drive gagal diunggah.');

        $media->refresh();
        $this->assertSame('approved', $media->status);
        $this->assertNull($media->drive_file_id);
        Storage::disk('local')->assertExists($media->path);
    }

    public function test_revoked_token_on_approval_marks_connection_revoked_and_keeps_photo_local(): void
    {
        $owner = User::factory()->create();
        $connection = $this->connection($owner);
        $event = $this->driveEvent($owner);
        $this->post('/u/'.$event->invitation_token.'/photos', [
            'photo' => UploadedFile::fake()->image('momen.jpg'),
        ]);
        $media = Media::query()->sole();

        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertSessionHas('status', 'Foto disetujui.')
            ->assertSessionHas('error', 'Foto tetap tersimpan lokal karena Google Drive gagal diunggah.');

        $media->refresh();
        $this->assertSame('approved', $media->status);
        $this->assertNull($media->drive_file_id);
        Storage::disk('local')->assertExists($media->path);
        $connection->refresh();
        $this->assertSame('revoked', $connection->status);
        $this->assertNull($connection->refresh_token);
    }

    public function test_local_event_approval_never_calls_google(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner, 'local');
        $media = $this->media($event, 'pending');
        Http::fake();

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertSessionHas('status', 'Foto disetujui.');

        $this->assertNull($media->fresh()->drive_file_id);
        Http::assertNothingSent();
    }

    public function test_delete_approved_drive_photo_removes_both_copies(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved', 'drive-file-123');
        $path = $media->path;
        $deleteAuth = '';
        $deleteMethod = '';

        Http::fake(function (Request $request) use (&$deleteAuth, &$deleteMethod) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'delete-access-token']);
            }
            if (str_contains($request->url(), 'googleapis.com/drive/v3/files/drive-file-123')) {
                $deleteAuth = $request->header('Authorization')[0] ?? '';
                $deleteMethod = $request->method();

                return Http::response([], 204);
            }

            return Http::response([], 404);
        });

        $this->actingAs($owner)->delete("/events/{$event->id}/media/{$media->id}")
            ->assertRedirect(route('media.index', $event))
            ->assertSessionHas('status', 'Foto dihapus.');

        $this->assertDatabaseMissing('media', ['id' => $media->id]);
        Storage::disk('local')->assertMissing($path);
        $this->assertSame('DELETE', $deleteMethod);
        $this->assertSame('Bearer delete-access-token', $deleteAuth);
    }

    public function test_delete_treats_already_missing_drive_copy_as_deleted(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved', 'drive-file-gone');
        $path = $media->path;

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'delete-access-token']);
            }

            return Http::response(['error' => 'notFound'], 404);
        });

        $this->actingAs($owner)->delete("/events/{$event->id}/media/{$media->id}")
            ->assertSessionHas('status', 'Foto dihapus.');

        $this->assertDatabaseMissing('media', ['id' => $media->id]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_delete_failure_preserves_local_photo_and_reports_error(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved', 'drive-file-fail');
        $path = $media->path;

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'delete-access-token']);
            }

            return Http::response(['error' => 'backendError'], 500);
        });

        $this->actingAs($owner)->delete("/events/{$event->id}/media/{$media->id}")
            ->assertRedirect(route('media.index', $event))
            ->assertSessionHas('error', 'Foto belum dihapus karena salinan Google Drive gagal dihapus. Coba lagi setelah koneksi Drive sehat.');

        $this->assertDatabaseHas('media', ['id' => $media->id, 'drive_file_id' => 'drive-file-fail']);
        Storage::disk('local')->assertExists($path);
    }

    public function test_local_delete_failure_after_drive_cleanup_keeps_metadata_and_reports_error(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved', 'drive-file-local-fail');

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'delete-access-token']);
            }
            if ($request->method() === 'DELETE') {
                return Http::response([], 204);
            }

            return Http::response([], 404);
        });

        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->with($media->path)->once()->andReturnTrue();
        $disk->shouldReceive('delete')->with($media->path)->once()->andReturnFalse();
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $this->actingAs($owner)->delete("/events/{$event->id}/media/{$media->id}")
            ->assertRedirect(route('media.index', $event))
            ->assertSessionHas('error', 'Foto belum dihapus karena file lokal gagal dihapus. Coba lagi.');

        $this->assertDatabaseHas('media', ['id' => $media->id, 'drive_file_id' => 'drive-file-local-fail']);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && str_contains($request->url(), 'googleapis.com/drive/v3/files/drive-file-local-fail'));
    }

    public function test_delete_refuses_to_orphan_drive_copy_when_drive_disconnected(): void
    {
        $owner = User::factory()->create();
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved', 'drive-orphan');
        $path = $media->path;
        Http::fake();

        $this->actingAs($owner)->delete("/events/{$event->id}/media/{$media->id}")
            ->assertRedirect(route('media.index', $event))
            ->assertSessionHas('error', 'Foto belum dihapus karena Google Drive tidak terhubung. Hubungkan kembali Drive lalu coba hapus lagi.');

        $this->assertDatabaseHas('media', ['id' => $media->id, 'drive_file_id' => 'drive-orphan']);
        Storage::disk('local')->assertExists($path);
        Http::assertNothingSent();
    }

    public function test_reject_approved_drive_photo_keeps_state_when_drive_delete_fails(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved', 'drive-file-reject');

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'delete-access-token']);
            }

            return Http::response(['error' => 'backendError'], 500);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/reject")
            ->assertSessionHas('error', 'Foto belum dihapus karena salinan Google Drive gagal dihapus. Coba lagi setelah koneksi Drive sehat.');
        $this->assertSame('approved', $media->fresh()->status);
        $this->assertSame('drive-file-reject', $media->fresh()->drive_file_id);
    }

    public function test_reject_approved_drive_photo_removes_drive_copy(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved', 'drive-file-reject');

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'delete-access-token']);
            }

            return Http::response([], 204);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/reject")
            ->assertSessionHas('status', 'Foto ditolak.');
        $this->assertSame('rejected', $media->fresh()->status);
        $this->assertNull($media->fresh()->drive_file_id);
        Storage::disk('local')->assertExists($media->path);
    }

    public function test_failed_drive_approval_offers_retry_and_retry_uploads(): void
    {
        $owner = User::factory()->create();
        $connection = $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved');

        $this->actingAs($owner)->get("/events/{$event->id}/media")
            ->assertOk()
            ->assertSee('Coba unggah ke Drive');

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'drive-access-token']);
            }

            return Http::response(['id' => 'retry-file-123']);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertSessionHas('status', 'Foto disetujui dan diunggah ke Google Drive.');

        $this->assertSame('retry-file-123', $media->fresh()->drive_file_id);
        $this->assertNotNull($connection->fresh()->last_synced_at);
    }

    public function test_deleting_event_removes_approved_drive_copies_and_local_files(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved', 'event-drive-file');
        $path = $media->path;

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'delete-access-token']);
            }

            return Http::response([], 204);
        });

        $this->actingAs($owner)->delete("/events/{$event->id}")
            ->assertRedirect('/events')
            ->assertSessionHas('status', 'Event dihapus.');

        $this->assertDatabaseMissing('events', ['id' => $event->id]);
        $this->assertDatabaseMissing('media', ['id' => $media->id]);
        Storage::disk('local')->assertMissing($path);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && str_contains($request->url(), 'googleapis.com/drive/v3/files/event-drive-file'));
    }

    public function test_failed_event_drive_delete_preserves_event_and_local_media(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved', 'event-drive-fail');
        $path = $media->path;

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'delete-access-token']);
            }

            return Http::response(['error' => 'backendError'], 500);
        });

        $this->actingAs($owner)->delete("/events/{$event->id}")
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', 'Event belum dihapus karena salinan Google Drive gagal dihapus. Coba lagi setelah koneksi Drive sehat.');

        $this->assertDatabaseHas('events', ['id' => $event->id]);
        $this->assertDatabaseHas('media', ['id' => $media->id, 'drive_file_id' => 'event-drive-fail']);
        Storage::disk('local')->assertExists($path);
    }

    public function test_timeout_reconciles_created_remote_file_and_reuses_its_id(): void
    {
        $owner = User::factory()->create();
        $connection = $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved');
        $uploadKey = pathinfo($media->path, PATHINFO_FILENAME);
        $listCalls = 0;
        $uploadPosts = 0;
        $listUrl = '';

        Http::fake(function (Request $request) use (&$listCalls, &$uploadPosts, &$listUrl) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'drive-access-token']);
            }
            if ($request->method() === 'GET' && str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files?')) {
                $listCalls++;
                $listUrl = $request->url();

                return Http::response(['files' => $listCalls >= 2 ? [['id' => 'remote-created-after-timeout']] : []]);
            }
            if (str_contains($request->url(), 'googleapis.com/upload/drive/v3/files')) {
                $uploadPosts++;

                return \Illuminate\Http\Client\Factory::failedConnection('timed out waiting for Drive response')($request);
            }

            return Http::response([], 404);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertRedirect(route('media.index', $event))
            ->assertSessionHas('status', 'Foto disetujui dan diunggah ke Google Drive.')
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $uploadPosts);
        $this->assertSame(2, $listCalls);
        $this->assertSame('remote-created-after-timeout', $media->fresh()->drive_file_id);
        $this->assertNotNull($connection->fresh()->last_synced_at);
        $decodedQuery = urldecode($listUrl);
        $this->assertStringContainsString("'folder-test' in parents", $decodedQuery);
        $this->assertStringContainsString("key='joinara_event_id' and value='{$event->id}'", $decodedQuery);
        $this->assertStringContainsString("key='joinara_upload_key' and value='{$uploadKey}'", $decodedQuery);
    }

    public function test_retry_after_unreconciled_timeout_reuses_remote_file_without_duplicate_create(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved');
        $listCalls = 0;
        $uploadPosts = 0;

        Http::fake(function (Request $request) use (&$listCalls, &$uploadPosts) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'drive-access-token']);
            }
            if ($request->method() === 'GET' && str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files?')) {
                $listCalls++;

                return Http::response(['files' => $listCalls >= 3 ? [['id' => 'remote-created-before-first-timeout']] : []]);
            }
            if (str_contains($request->url(), 'googleapis.com/upload/drive/v3/files')) {
                $uploadPosts++;

                return \Illuminate\Http\Client\Factory::failedConnection('timed out waiting for Drive response')($request);
            }

            return Http::response([], 404);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertSessionHas('status', 'Foto disetujui.')
            ->assertSessionHas('error', 'Foto tetap tersimpan lokal karena Google Drive gagal diunggah.');

        $this->assertSame('approved', $media->fresh()->status);
        $this->assertNull($media->fresh()->drive_file_id);
        $this->assertSame(1, $uploadPosts);
        $this->assertSame(2, $listCalls);

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertSessionHas('status', 'Foto disetujui dan diunggah ke Google Drive.');

        $this->assertSame(1, $uploadPosts);
        $this->assertSame(3, $listCalls);
        $this->assertSame('remote-created-before-first-timeout', $media->fresh()->drive_file_id);
    }

    public function test_delete_after_unreconciled_timeout_finds_and_deletes_remote_orphan(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'approved');
        $path = $media->path;
        $listCalls = 0;
        $uploadPosts = 0;
        $deletedUrls = [];

        Http::fake(function (Request $request) use (&$listCalls, &$uploadPosts, &$deletedUrls) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'drive-access-token']);
            }
            if ($request->method() === 'GET' && str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files?')) {
                $listCalls++;

                return Http::response(['files' => $listCalls >= 3 ? [['id' => 'remote-orphan-1'], ['id' => 'remote-orphan-2']] : []]);
            }
            if (str_contains($request->url(), 'googleapis.com/upload/drive/v3/files')) {
                $uploadPosts++;

                return \Illuminate\Http\Client\Factory::failedConnection('timed out waiting for Drive response')($request);
            }
            if ($request->method() === 'DELETE' && str_contains($request->url(), 'googleapis.com/drive/v3/files/')) {
                $deletedUrls[] = $request->url();

                return Http::response([], 204);
            }

            return Http::response([], 404);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertSessionHas('error', 'Foto tetap tersimpan lokal karena Google Drive gagal diunggah.');
        $this->assertNull($media->fresh()->drive_file_id);

        $this->actingAs($owner)->delete("/events/{$event->id}/media/{$media->id}")
            ->assertRedirect(route('media.index', $event))
            ->assertSessionHas('status', 'Foto dihapus.');

        $this->assertSame(1, $uploadPosts);
        $this->assertSame(3, $listCalls);
        $this->assertCount(2, $deletedUrls);
        $this->assertStringContainsString('/files/remote-orphan-1', $deletedUrls[0]);
        $this->assertStringContainsString('/files/remote-orphan-2', $deletedUrls[1]);
        $this->assertDatabaseMissing('media', ['id' => $media->id]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_concurrent_reject_is_blocked_while_approval_upload_is_in_flight(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'pending');
        $nestedReject = null;
        $uploadPosts = 0;
        $deleteUrls = [];

        Http::fake(function (Request $request) use (&$nestedReject, &$uploadPosts, &$deleteUrls, $owner, $event, $media) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'drive-access-token']);
            }
            if ($request->method() === 'GET' && str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files?')) {
                return Http::response(['files' => []]);
            }
            if (str_contains($request->url(), 'googleapis.com/upload/drive/v3/files')) {
                $uploadPosts++;
                // Overlap a reject request at the exact point where the old code
                // had approved status but no persisted drive_file_id yet.
                $nestedReject = $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/reject");
                $nestedReject->assertRedirect(route('media.index', $event))
                    ->assertSessionHas('error', 'Foto sedang diproses. Coba lagi sebentar.');

                return Http::response(['id' => 'drive-file-locked']);
            }
            if ($request->method() === 'DELETE' && str_contains($request->url(), 'googleapis.com/drive/v3/files/')) {
                $deleteUrls[] = $request->url();

                return Http::response([], 204);
            }

            return Http::response([], 404);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertRedirect(route('media.index', $event))
            ->assertSessionHas('status', 'Foto disetujui dan diunggah ke Google Drive.');

        $this->assertNotNull($nestedReject);
        $this->assertSame('approved', $media->fresh()->status);
        $this->assertSame('drive-file-locked', $media->fresh()->drive_file_id);
        $this->assertSame([], $deleteUrls);

        // Once approval releases the lock, reject removes the Drive copy.
        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/reject")
            ->assertSessionHas('status', 'Foto ditolak.');
        $this->assertSame('rejected', $media->fresh()->status);
        $this->assertNull($media->fresh()->drive_file_id);
        $this->assertCount(1, $deleteUrls);
        $this->assertStringContainsString('/files/drive-file-locked', $deleteUrls[0]);
    }

    public function test_concurrent_delete_is_blocked_while_approval_upload_is_in_flight(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'pending');
        $path = $media->path;
        $nestedDelete = null;
        $uploadPosts = 0;
        $deleteUrls = [];

        Http::fake(function (Request $request) use (&$nestedDelete, &$uploadPosts, &$deleteUrls, $owner, $event, $media) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'drive-access-token']);
            }
            if ($request->method() === 'GET' && str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files?')) {
                return Http::response(['files' => []]);
            }
            if (str_contains($request->url(), 'googleapis.com/upload/drive/v3/files')) {
                $uploadPosts++;
                $nestedDelete = $this->actingAs($owner)->delete("/events/{$event->id}/media/{$media->id}");
                $nestedDelete->assertRedirect(route('media.index', $event))
                    ->assertSessionHas('error', 'Foto sedang diproses. Coba lagi sebentar.');

                return Http::response(['id' => 'drive-file-delete-race']);
            }
            if ($request->method() === 'DELETE' && str_contains($request->url(), 'googleapis.com/drive/v3/files/')) {
                $deleteUrls[] = $request->url();

                return Http::response([], 204);
            }

            return Http::response([], 404);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertSessionHas('status', 'Foto disetujui dan diunggah ke Google Drive.');

        $this->assertNotNull($nestedDelete);
        $this->assertDatabaseHas('media', ['id' => $media->id, 'status' => 'approved', 'drive_file_id' => 'drive-file-delete-race']);
        Storage::disk('local')->assertExists($path);
        $this->assertSame([], $deleteUrls);

        $this->actingAs($owner)->delete("/events/{$event->id}/media/{$media->id}")
            ->assertSessionHas('status', 'Foto dihapus.');
        $this->assertDatabaseMissing('media', ['id' => $media->id]);
        Storage::disk('local')->assertMissing($path);
        $this->assertCount(1, $deleteUrls);
        $this->assertStringContainsString('/files/drive-file-delete-race', $deleteUrls[0]);
    }

    public function test_concurrent_event_delete_is_blocked_while_approval_upload_is_in_flight(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'pending');
        $nestedEventDelete = null;
        $deleteUrls = [];

        Http::fake(function (Request $request) use (&$nestedEventDelete, &$deleteUrls, $owner, $event, $media) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'drive-access-token']);
            }
            if ($request->method() === 'GET' && str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files?')) {
                return Http::response(['files' => []]);
            }
            if (str_contains($request->url(), 'googleapis.com/upload/drive/v3/files')) {
                $nestedEventDelete = $this->actingAs($owner)->delete("/events/{$event->id}");
                $nestedEventDelete->assertRedirect(route('events.show', $event))
                    ->assertSessionHas('error', 'Event sedang diproses. Coba lagi sebentar.');

                return Http::response(['id' => 'drive-file-event-race']);
            }
            if ($request->method() === 'DELETE' && str_contains($request->url(), 'googleapis.com/drive/v3/files/')) {
                $deleteUrls[] = $request->url();

                return Http::response([], 204);
            }

            return Http::response([], 404);
        });

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertSessionHas('status', 'Foto disetujui dan diunggah ke Google Drive.');

        $this->assertNotNull($nestedEventDelete);
        $this->assertDatabaseHas('events', ['id' => $event->id]);
        $this->assertDatabaseHas('media', ['id' => $media->id, 'drive_file_id' => 'drive-file-event-race']);
        $this->assertSame([], $deleteUrls);

        $this->actingAs($owner)->delete("/events/{$event->id}")
            ->assertRedirect('/events')
            ->assertSessionHas('status', 'Event dihapus.');
        $this->assertDatabaseMissing('events', ['id' => $event->id]);
        $this->assertCount(1, $deleteUrls);
        $this->assertStringContainsString('/files/drive-file-event-race', $deleteUrls[0]);
    }

    public function test_rejected_photo_cannot_be_approved_to_drive(): void
    {
        $owner = User::factory()->create();
        $this->connection($owner);
        $event = $this->driveEvent($owner);
        $media = $this->media($event, 'rejected');
        Http::fake();

        $this->actingAs($owner)->patch("/events/{$event->id}/media/{$media->id}/approve")
            ->assertRedirect(route('media.index', $event))
            ->assertSessionHas('error', 'Foto sudah ditolak. Muat ulang halaman bila ingin mengubahnya.');

        $this->assertSame('rejected', $media->fresh()->status);
        $this->assertNull($media->fresh()->drive_file_id);
        Http::assertNothingSent();
    }
}
