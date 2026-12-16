<?php

namespace Tests\Feature;

use App\Http\Kernel;
use App\Models\CheckIn;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * QA regression for PR #23:
 * - CSV injection neutralisation in the guest export
 * - explicit CSRF rejection (the framework skips CSRF inside the testing env)
 * - explicit throttle behaviour for guests.store and checkin.store
 */
class SecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function ownerWithEvent(): array
    {
        $owner = User::factory()->create();
        $event = $owner->events()->create([
            'name' => 'Raka & Amira',
            'starts_at' => '2026-12-12T09:00',
            'partner_1' => 'Raka',
            'partner_2' => 'Amira',
        ]);

        return [$owner, $event];
    }

    private function guest(Event $event, string $name, string $code, ?string $message = null): Guest
    {
        $guest = $event->guests()->create(['name' => $name, 'unique_code' => $code]);

        Rsvp::create([
            'guest_id' => $guest->id,
            'event_id' => $event->id,
            'status' => 'attending',
            'plus_ones' => 0,
            'message' => $message,
        ]);

        return $guest;
    }

    /** @return array<int, array<int, string>> */
    private function exportRows(string $csv): array
    {
        $body = substr($csv, 3); // strip UTF-8 BOM

        return array_values(array_map(
            fn (string $line) => str_getcsv($line),
            array_filter(explode("\n", trim($body)), fn ($line) => $line !== '')
        ));
    }

    public function test_csv_export_neutralises_formula_leading_cells(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $this->guest($event, '=HYPERLINK("http://evil","klik")', '=CODE-FORMULA', '=cmd|calc');
        $this->guest($event, '+62812345678', '+PLUS-CODE', '+plus message');
        $this->guest($event, '-2+3', '-MIN-CODE', '-minus message');
        $this->guest($event, '@SUM(1+1)', '@AT-CODE', '@at message');
        $this->guest($event, 'Budi Santoso', 'BUDI-FAM', 'Selamat ya!');

        $rows = $this->exportRows($this->actingAs($owner)->get("/events/{$event->id}/export.csv")->streamedContent());

        $this->assertSame(['nama', 'kode_undangan', 'status', 'jumlah_tamu', 'pesan', 'waktu_konfirmasi'], $rows[0]);

        // Formula-leading text cells are prefixed with a single quote, values stay readable.
        $dangerous = [
            '=CODE-FORMULA' => '=HYPERLINK("http://evil","klik")',
            '+PLUS-CODE' => '+62812345678',
            '-MIN-CODE' => '-2+3',
            '@AT-CODE' => '@SUM(1+1)',
        ];

        foreach (array_slice($rows, 1) as $row) {
            $rawCode = ltrim($row[1], "'");
            if (! array_key_exists($rawCode, $dangerous)) {
                continue;
            }

            $this->assertStringStartsWith("'", $row[0], 'Nama harus dinetralkan: '.$row[0]);
            $this->assertStringStartsWith("'", $row[1], 'Kode harus dinetralkan: '.$row[1]);
            $this->assertStringStartsWith("'", $row[4], 'Pesan harus dinetralkan: '.$row[4]);
        }

        // Neutralised, not mangled: the original text is preserved after the quote.
        $byCode = collect(array_slice($rows, 1))->keyBy(fn ($row) => ltrim($row[1], "'"));
        $this->assertSame(
            '\'=HYPERLINK("http://evil","klik")',
            $byCode['=CODE-FORMULA'][0]
        );
        $this->assertSame("'=cmd|calc", $byCode['=CODE-FORMULA'][4]);

        // A safe row is untouched — no stray quote changes visible data.
        $safe = $byCode['BUDI-FAM'];
        $this->assertSame('Budi Santoso', $safe[0]);
        $this->assertSame('BUDI-FAM', $safe[1]);
        $this->assertSame('Selamat ya!', $safe[4]);
        $this->assertSame('Hadir', $safe[2]);
        $this->assertSame('1', $safe[3]);
    }

    public function test_csv_neutralisation_does_not_change_dashboard_display(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $this->guest($event, '=HYPERLINK("http://evil")', 'EQ-CODE1', '=cmd');

        // The UI shows the raw name; only the CSV export is neutralised.
        $this->actingAs($owner)
            ->get("/events/{$event->id}/guests")
            ->assertOk()
            ->assertSee('=HYPERLINK(&quot;http://evil&quot;)', false);
    }

    // ---------------------------------------------------------------- CSRF

    /**
     * CSRF is skipped automatically inside the testing env, so these tests exercise the real
     * middleware with the env temporarily flipped to a non-testing value.
     */
    private function assertCsrfRejects(string $uri, string $method = 'POST'): void
    {
        $original = $this->app['env'];

        try {
            $this->app['env'] = 'production';
            $session = $this->app['session']->driver();
            $session->start();
            $session->put('_token', 'the-real-token');

            $request = Request::create($uri, $method);
            $request->setLaravelSession($session);

            $this->app->make(VerifyCsrfToken::class)
                ->handle($request, fn () => response('reached-controller'));
        } finally {
            $this->app['env'] = $original;
        }
    }

    public function test_guest_store_rejects_missing_csrf_token(): void
    {
        $this->expectException(TokenMismatchException::class);

        $this->assertCsrfRejects('/events/1/guests');
    }

    public function test_guest_store_rejects_invalid_csrf_token(): void
    {
        $this->expectException(TokenMismatchException::class);

        $this->app['env'] = 'production';

        try {
            $session = $this->app['session']->driver();
            $session->start();
            $session->put('_token', 'the-real-token');

            $request = Request::create('/events/1/guests', 'POST', ['_token' => 'wrong-token']);
            $request->setLaravelSession($session);

            $this->app->make(VerifyCsrfToken::class)->handle($request, fn () => response('reached'));
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_checkin_store_rejects_missing_csrf_token(): void
    {
        $this->expectException(TokenMismatchException::class);

        $this->assertCsrfRejects('/events/1/checkin');
    }

    public function test_csrf_middleware_accepts_a_valid_token(): void
    {
        $original = $this->app['env'];

        try {
            $this->app['env'] = 'production';
            $session = $this->app['session']->driver();
            $session->start();
            $session->put('_token', 'good-token');

            $request = Request::create('/events/1/guests', 'POST', ['_token' => 'good-token']);
            $request->setLaravelSession($session);

            $response = $this->app->make(VerifyCsrfToken::class)
                ->handle($request, fn () => response('reached-controller'));

            $this->assertSame('reached-controller', $response->getContent());
        } finally {
            $this->app['env'] = $original;
        }
    }

    public function test_sensitive_post_routes_are_behind_csrf_and_auth(): void
    {
        foreach (['guests.store', 'guests.update', 'guests.destroy', 'checkin.store'] as $name) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();

            $this->assertContains('auth', $middleware, "{$name} harus di balik auth");
            $this->assertContains(
                ValidateCsrfToken::class,
                $this->app->make(Kernel::class)->getMiddlewareGroups()['web'],
                'CSRF harus aktif di grup web'
            );
        }
    }

    // ------------------------------------------------------------- throttle

    public function test_guest_store_is_throttled_to_30_per_minute(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $middleware = Route::getRoutes()->getByName('guests.store')->gatherMiddleware();
        $this->assertContains('throttle:30,1', $middleware, 'Middleware aktual guests.store harus throttle:30,1');

        RateLimiter::clear('');

        for ($i = 1; $i <= 30; $i++) {
            $this->actingAs($owner)
                ->post("/events/{$event->id}/guests", [
                    'guest_name' => 'Tamu '.$i,
                    'invitation_code' => 'TAMU-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                ])
                ->assertRedirect("/events/{$event->id}/guests");
        }

        $this->actingAs($owner)
            ->post("/events/{$event->id}/guests", [
                'guest_name' => 'Tamu ke-31',
                'invitation_code' => 'TAMU-0031',
            ])
            ->assertStatus(429);

        $this->assertDatabaseMissing('guests', ['unique_code' => 'TAMU-0031']);
    }

    public function test_checkin_store_is_throttled_to_120_per_minute(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $middleware = Route::getRoutes()->getByName('checkin.store')->gatherMiddleware();
        $this->assertContains('throttle:120,1', $middleware, 'Middleware aktual checkin.store harus throttle:120,1');

        $guests = collect(range(1, 120))->map(fn ($i) => $this->guest(
            $event,
            'Tamu '.$i,
            'CHK-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT)
        ));

        foreach ($guests as $guest) {
            $this->actingAs($owner)
                ->postJson("/events/{$event->id}/checkin", ['guest_id' => $guest->id, 'method' => 'manual'])
                ->assertOk();
        }

        $extra = $this->guest($event, 'Tamu 121', 'CHK-0121');

        $this->actingAs($owner)
            ->postJson("/events/{$event->id}/checkin", ['guest_id' => $extra->id, 'method' => 'manual'])
            ->assertStatus(429);

        $this->assertSame(120, CheckIn::where('event_id', $event->id)->count());
    }
}
