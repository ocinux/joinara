<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestListTest extends TestCase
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

    private function guest(Event $event, string $name, string $code, ?string $status = null, int $partySize = 1): Guest
    {
        $guest = $event->guests()->create(['name' => $name, 'unique_code' => $code]);

        if ($status) {
            Rsvp::create([
                'guest_id' => $guest->id,
                'event_id' => $event->id,
                'status' => $status,
                'plus_ones' => max(0, $partySize - 1),
                'message' => 'Selamat ya!',
            ]);
        }

        return $guest;
    }

    public function test_guest_list_shows_rsvp_status_and_party_size(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $this->guest($event, 'Budi Santoso', 'BUDI-FAM', 'attending', 2);
        $this->guest($event, 'Rina Kusuma', 'RINA-Q1X7', 'declined');
        $this->guest($event, 'Tanpa RSVP', 'NO-RSVP');

        $response = $this->actingAs($owner)->get("/events/{$event->id}/guests");

        $response->assertOk()
            ->assertSee('Tamu &amp; RSVP', false)
            ->assertSee('Budi Santoso')
            ->assertSee('Hadir')
            ->assertSee('Tidak hadir')
            ->assertSee('Belum konfirmasi')
            ->assertSee('Rina Kusuma')
            ->assertSee('Total tamu: 3');

        // Dashboard stats: 1 attending (2 people), 1 declined, 1 pending.
        $response->assertViewHas('stats', fn (array $stats) => $stats['hadir'] === 1
            && $stats['headcount'] === 2
            && $stats['tidak'] === 1
            && $stats['belum'] === 1
            && $stats['total'] === 3);
    }

    public function test_owner_can_add_and_delete_guest(): void
    {
        [$owner, $event] = $this->ownerWithEvent();

        $this->actingAs($owner)
            ->post("/events/{$event->id}/guests", ['guest_name' => 'Sari', 'invitation_code' => 'SARI-2026'])
            ->assertRedirect("/events/{$event->id}/guests")
            ->assertSessionHas('status', 'Tamu berhasil ditambahkan.');

        $guest = Guest::where('unique_code', 'SARI-2026')->firstOrFail();
        $this->assertSame($event->id, $guest->event_id);

        $this->actingAs($owner)
            ->delete("/events/{$event->id}/guests/{$guest->id}")
            ->assertRedirect("/events/{$event->id}/guests")
            ->assertSessionHas('status', 'Tamu dihapus.');

        $this->assertDatabaseMissing('guests', ['id' => $guest->id]);
    }

    public function test_duplicate_code_is_rejected_across_events(): void
    {
        [$ownerA, $eventA] = $this->ownerWithEvent();
        [, $eventB] = $this->ownerWithEvent();
        $this->guest($eventB, 'Orang Lain', 'TAKEN-01');

        $this->actingAs($ownerA)
            ->post("/events/{$eventA->id}/guests", ['guest_name' => 'Baru', 'invitation_code' => 'TAKEN-01'])
            ->assertSessionHasErrors(['invitation_code' => 'Kode sudah dipakai, gunakan kode lain.']);

        $this->assertDatabaseCount('guests', 1);
    }

    public function test_code_format_is_validated(): void
    {
        [$owner, $event] = $this->ownerWithEvent();

        $this->actingAs($owner)
            ->post("/events/{$event->id}/guests", ['guest_name' => 'X', 'invitation_code' => 'ab'])
            ->assertSessionHasErrors('invitation_code');
    }

    public function test_csv_mirrors_dashboard(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $this->guest($event, 'Budi Santoso', 'BUDI-FAM', 'attending', 2);
        $this->guest($event, 'Rina Kusuma', 'RINA-Q1X7', 'declined');

        $response = $this->actingAs($owner)->get("/events/{$event->id}/export.csv");

        $response->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $rows = array_map(
            fn (string $line) => str_getcsv($line),
            array_filter(explode("\n", trim(substr($csv, 3))))
        );

        $this->assertSame(['nama', 'kode_undangan', 'status', 'jumlah_tamu', 'pesan', 'waktu_konfirmasi'], $rows[0]);
        $this->assertSame('Budi Santoso', $rows[1][0]);
        $this->assertSame('BUDI-FAM', $rows[1][1]);
        $this->assertSame('Hadir', $rows[1][2]);
        $this->assertSame('2', $rows[1][3]);
        $this->assertSame('Selamat ya!', $rows[1][4]);
        $this->assertNotSame('', $rows[1][5]);
        $this->assertSame(['Rina Kusuma', 'RINA-Q1X7', 'Tidak hadir', '', 'Selamat ya!'], array_slice($rows[2], 0, 5));
        $this->assertStringContainsString('tamu-raka-amira-', $response->headers->get('content-disposition'));
    }

    public function test_status_filter_narrows_the_list(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $this->guest($event, 'Budi Santoso', 'BUDI-FAM', 'attending', 2);
        $this->guest($event, 'Rina Kusuma', 'RINA-Q1X7', 'declined');

        $this->actingAs($owner)
            ->get("/events/{$event->id}/guests?status=hadir")
            ->assertOk()
            ->assertViewHas('filter', 'hadir')
            ->assertViewHas('guests', fn ($guests) => $guests->count() === 1
                && $guests->first()->name === 'Budi Santoso');

        // Unknown filter falls back to "semua".
        $this->actingAs($owner)
            ->get("/events/{$event->id}/guests?status=bogus")
            ->assertViewHas('filter', 'semua');
    }

    public function test_guests_are_isolated_per_owner(): void
    {
        [$ownerA, $eventA] = $this->ownerWithEvent();
        [$ownerB, $eventB] = $this->ownerWithEvent();
        $guestB = $this->guest($eventB, 'Tamu B', 'GUEST-B1');

        $this->actingAs($ownerA)->get("/events/{$eventB->id}/guests")->assertNotFound();
        $this->actingAs($ownerA)->get("/events/{$eventB->id}/export.csv")->assertNotFound();
        $this->actingAs($ownerA)
            ->post("/events/{$eventB->id}/guests", ['guest_name' => 'Nyusup', 'invitation_code' => 'NYUSUP-1'])
            ->assertNotFound();
        $this->actingAs($ownerA)->delete("/events/{$eventB->id}/guests/{$guestB->id}")->assertNotFound();
        $this->assertDatabaseHas('guests', ['id' => $guestB->id]);

        // Event A's own list must never leak event B guests.
        $this->actingAs($ownerA)->get("/events/{$eventA->id}/guests")->assertDontSee('Tamu B');
    }

    public function test_guest_pages_require_login(): void
    {
        [, $event] = $this->ownerWithEvent();

        $this->get("/events/{$event->id}/guests")->assertRedirect('/login');
        $this->get("/events/{$event->id}/export.csv")->assertRedirect('/login');
    }

    public function test_guest_table_has_accessible_structure(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $this->guest($event, 'Budi Santoso', 'BUDI-FAM', 'attending', 2);

        $response = $this->actingAs($owner)->get("/events/{$event->id}/guests");

        $response->assertOk()
            ->assertSee('role="region"', false)
            ->assertSee('<caption id="guest-caption">Daftar tamu Raka &amp; Amira</caption>', false)
            ->assertSee('aria-label="Salin link untuk Budi Santoso"', false)
            ->assertSee('aria-label="Hapus tamu Budi Santoso"', false)
            ->assertSee('<dialog id="confirm-delete-', false)
            ->assertSee('autofocus>Batal', false)
            ->assertSee('pattern="[A-Za-z0-9-]{6,32}"', false)
            ->assertSee('Kode unik per tamu. Dipakai di link undangan.');
    }

    public function test_update_renames_guest_and_changes_code(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $guest = $this->guest($event, 'Budi', 'BUDI-FAM');

        $this->actingAs($owner)
            ->patch("/events/{$event->id}/guests/{$guest->id}", ['guest_name' => 'Budi Santoso', 'invitation_code' => 'BUDI-2026'])
            ->assertRedirect("/events/{$event->id}/guests")
            ->assertSessionHas('status', 'Tamu diperbarui.');

        $this->assertDatabaseHas('guests', ['id' => $guest->id, 'name' => 'Budi Santoso', 'unique_code' => 'BUDI-2026']);
    }

    public function test_update_keeps_own_code_but_rejects_taken_code(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $guest = $this->guest($event, 'Budi', 'BUDI-FAM');
        $this->guest($event, 'Rina', 'RINA-Q1X7');

        // Saving without changing the code must not trip the unique rule.
        $this->actingAs($owner)
            ->patch("/events/{$event->id}/guests/{$guest->id}", ['guest_name' => 'Budi S.', 'invitation_code' => 'BUDI-FAM'])
            ->assertRedirect("/events/{$event->id}/guests");

        $this->actingAs($owner)
            ->patch("/events/{$event->id}/guests/{$guest->id}", ['guest_name' => 'Budi S.', 'invitation_code' => 'RINA-Q1X7'])
            ->assertSessionHasErrors(['invitation_code' => 'Kode sudah dipakai, gunakan kode lain.']);
    }

    public function test_update_is_owner_scoped(): void
    {
        [$ownerA, $eventA] = $this->ownerWithEvent();
        [$ownerB, $eventB] = $this->ownerWithEvent();
        $guestB = $this->guest($eventB, 'Tamu B', 'GUEST-B1');

        $this->actingAs($ownerA)
            ->patch("/events/{$eventA->id}/guests/{$guestB->id}", ['guest_name' => 'Nyusup', 'invitation_code' => 'NYUSUP-1'])
            ->assertNotFound();

        $this->assertDatabaseHas('guests', ['id' => $guestB->id, 'name' => 'Tamu B']);
    }

    public function test_empty_state_when_no_guests(): void
    {
        [$owner, $event] = $this->ownerWithEvent();

        $this->actingAs($owner)
            ->get("/events/{$event->id}/guests")
            ->assertOk()
            ->assertSee('Belum ada tamu.')
            ->assertSee('Tambah tamu pertama');
    }
}
