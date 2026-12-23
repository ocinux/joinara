<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\StorageConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleDriveOAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google_drive.client_id' => 'test-client-id',
            'services.google_drive.client_secret' => 'test-client-secret',
            'services.google_drive.redirect_uri' => 'http://localhost:8000/auth/google/callback',
            'services.google_drive.folder_id' => 'folder-test',
        ]);
    }

    public function test_oauth_start_redirects_to_google_with_pkce_and_state(): void
    {
        $owner = User::factory()->create();
        $event = $owner->events()->create(['name' => 'Event Owner', 'starts_at' => '2027-02-14 10:00:00']);

        $response = $this->actingAs($owner)->get(route('google.drive.redirect', ['event' => $event->id]));

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $parts = parse_url($location);
        parse_str($parts['query'] ?? '', $query);

        $this->assertSame('accounts.google.com', $parts['host']);
        $this->assertSame('/o/oauth2/v2/auth', $parts['path']);
        $this->assertSame('test-client-id', $query['client_id']);
        $this->assertSame('http://localhost:8000/auth/google/callback', $query['redirect_uri']);
        $this->assertSame('code', $query['response_type']);
        $this->assertStringContainsString('https://www.googleapis.com/auth/drive.file', $query['scope']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertSame('consent', $query['prompt']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(session('google_oauth_state'), $query['state']);
        $this->assertSame($event->id, session('google_oauth_return_event'));

        $expected = rtrim(strtr(base64_encode(hash('sha256', session('google_oauth_verifier'), true)), '+/', '-_'), '=');
        $this->assertSame($expected, $query['code_challenge']);
    }

    public function test_callback_exchanges_code_and_stores_only_encrypted_refresh_token(): void
    {
        $owner = User::factory()->create();
        $event = $owner->events()->create(['name' => 'Event Owner', 'starts_at' => '2027-02-14 10:00:00']);
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response([
                    'access_token' => 'fake-access-token',
                    'refresh_token' => 'fake-refresh-token',
                    'expires_in' => 3600,
                    'scope' => 'openid email https://www.googleapis.com/auth/drive.file',
                    'token_type' => 'Bearer',
                ]);
            }
            if (str_contains($request->url(), 'userinfo')) {
                return Http::response(['email' => 'owner@example.com']);
            }

            return Http::response([], 404);
        });

        $response = $this->actingAs($owner)
            ->withSession([
                'google_oauth_state' => 'valid-state',
                'google_oauth_verifier' => 'valid-verifier',
                'google_oauth_return_event' => $event->id,
            ])
            ->get('/auth/google/callback?state=valid-state&code=auth-code');

        $response->assertRedirect(route('events.storage', $event));
        $response->assertSessionHas('status', 'Google Drive terhubung.');
        $response->assertSessionMissing('google_oauth_state');
        $response->assertSessionMissing('google_oauth_verifier');

        $connection = StorageConnection::query()->sole();
        $this->assertSame($owner->id, $connection->owner_id);
        $this->assertSame('owner@example.com', $connection->google_email);
        $this->assertSame('folder-test', $connection->folder_id);
        $this->assertSame('connected', $connection->status);
        $this->assertSame('fake-refresh-token', $connection->refresh_token);
        $this->assertArrayNotHasKey('refresh_token', $connection->toArray());

        $raw = DB::table('storage_connections')->where('id', $connection->id)->first();
        $this->assertNotSame('fake-refresh-token', $raw->refresh_token);
        $this->assertStringNotContainsString('fake-refresh-token', $raw->refresh_token);
        foreach ((array) $raw as $value) {
            $this->assertStringNotContainsString('fake-access-token', (string) $value);
        }

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/token')
            && $request['code'] === 'auth-code'
            && $request['code_verifier'] === 'valid-verifier'
            && $request['redirect_uri'] === 'http://localhost:8000/auth/google/callback'
            && $request['client_secret'] === 'test-client-secret');
    }

    public function test_callback_rejects_invalid_state_without_calling_google(): void
    {
        $owner = User::factory()->create();
        Http::fake();

        $response = $this->actingAs($owner)
            ->withSession(['google_oauth_state' => 'expected-state', 'google_oauth_verifier' => 'verifier'])
            ->get('/auth/google/callback?state=wrong-state&code=auth-code');

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('error', 'Sesi otorisasi tidak valid. Coba hubungkan ulang.');
        $this->assertSame(0, StorageConnection::count());
        Http::assertNothingSent();
    }

    public function test_callback_handles_denied_consent(): void
    {
        $owner = User::factory()->create();
        $event = $owner->events()->create(['name' => 'Event Owner', 'starts_at' => '2027-02-14 10:00:00']);
        Http::fake();

        $response = $this->actingAs($owner)
            ->withSession([
                'google_oauth_state' => 'state',
                'google_oauth_verifier' => 'verifier',
                'google_oauth_return_event' => $event->id,
            ])
            ->get('/auth/google/callback?error=access_denied&state=state');

        $response->assertRedirect(route('events.storage', $event));
        $response->assertSessionHas('error', 'Otorisasi Google dibatalkan.');
        $this->assertSame(0, StorageConnection::count());
        Http::assertNothingSent();
    }

    public function test_reconnect_keeps_existing_refresh_token_when_google_omits_it(): void
    {
        $owner = User::factory()->create();
        $connection = $owner->storageConnection()->create([
            'google_email' => 'old@example.com',
            'folder_id' => 'folder-test',
            'refresh_token' => 'old-refresh-token',
            'status' => 'connected',
        ]);
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/token')) {
                return Http::response(['access_token' => 'new-access-token', 'scope' => 'openid email']);
            }

            return Http::response(['email' => 'new@example.com']);
        });

        $this->actingAs($owner)
            ->withSession(['google_oauth_state' => 'state', 'google_oauth_verifier' => 'verifier'])
            ->get('/auth/google/callback?state=state&code=new-code')
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'Google Drive terhubung.');

        $connection->refresh();
        $this->assertSame('old-refresh-token', $connection->refresh_token);
        $this->assertSame('new@example.com', $connection->google_email);
    }

    public function test_disconnect_revokes_token_resets_events_and_keeps_drive_files(): void
    {
        $owner = User::factory()->create();
        $event = $owner->events()->create([
            'name' => 'Drive Event',
            'starts_at' => '2027-02-14 10:00:00',
            'storage_provider' => 'google-drive',
        ]);
        $media = $event->media()->create(['path' => 'media/event-'.$event->id.'/a.jpg', 'status' => 'approved', 'drive_file_id' => 'drive-file-1']);
        $owner->storageConnection()->create([
            'google_email' => 'owner@example.com',
            'folder_id' => 'folder-test',
            'refresh_token' => 'refresh-to-revoke',
            'status' => 'connected',
        ]);
        Http::fake([ 'https://oauth2.googleapis.com/revoke' => Http::response([], 200) ]);

        $response = $this->actingAs($owner)->post('/auth/google/disconnect', ['event' => $event->id]);

        $response->assertRedirect(route('events.storage', $event));
        $response->assertSessionHas('status', 'Google Drive diputuskan. File yang sudah ada di Drive tidak dihapus.');
        $this->assertSame(0, StorageConnection::count());
        $this->assertSame('local', $event->fresh()->storage_provider);
        $this->assertSame('drive-file-1', $media->fresh()->drive_file_id);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/revoke'
            && $request['token'] === 'refresh-to-revoke');
    }

    public function test_owner_cannot_start_oauth_for_another_owners_event(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $event = $other->events()->create(['name' => 'Other Event', 'starts_at' => '2027-02-14 10:00:00']);

        $this->actingAs($owner)->get(route('google.drive.redirect', ['event' => $event->id]))->assertNotFound();
    }

    public function test_oauth_routes_require_login(): void
    {
        $this->get('/auth/google')->assertRedirect('/login');
        $this->get('/auth/google/callback')->assertRedirect('/login');
        $this->post('/auth/google/test-upload')->assertRedirect('/login');
        $this->post('/auth/google/disconnect')->assertRedirect('/login');
    }
}
