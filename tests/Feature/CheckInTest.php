<?php

namespace Tests\Feature;

use App\Models\CheckIn;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckInTest extends TestCase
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

    private function guest(Event $event, string $name, string $code, string $rsvp = 'attending', int $partySize = 2): Guest
    {
        $guest = $event->guests()->create(['name' => $name, 'unique_code' => $code]);

        Rsvp::create([
            'guest_id' => $guest->id,
            'event_id' => $event->id,
            'status' => $rsvp,
            'plus_ones' => max(0, $partySize - 1),
        ]);

        return $guest;
    }

    public function test_checkin_page_renders_for_owner(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $this->guest($event, 'Budi Santoso', 'BUDI-FAM');

        $this->actingAs($owner)
            ->get("/events/{$event->id}/checkin")
            ->assertOk()
            ->assertSee('Check-in Tamu')
            ->assertSee('Mulai Scan')
            ->assertSee('Cari Nama (manual)')
            ->assertSee('Hadir: 0 dari 1 tamu');
    }

    public function test_scan_by_code_marks_guest_present(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $guest = $this->guest($event, 'Budi Santoso', 'BUDI-FAM');

        $response = $this->actingAs($owner)->postJson("/events/{$event->id}/checkin", ['code' => 'BUDI-FAM', 'method' => 'qr']);

        $response->assertOk()->assertJson([
            'status' => 'created',
            'guest' => 'Budi Santoso',
            'attended' => 1,
            'total' => 1,
        ]);

        $this->assertDatabaseHas('check_ins', ['event_id' => $event->id, 'guest_id' => $guest->id, 'method' => 'qr']);
        $this->assertMatchesRegularExpression('/^\d{2}\.\d{2}$/', $response->json('time'));
    }

    public function test_repeat_scan_is_idempotent_and_keeps_first_time(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $guest = $this->guest($event, 'Budi Santoso', 'BUDI-FAM');

        $first = $this->actingAs($owner)->postJson("/events/{$event->id}/checkin", ['code' => 'BUDI-FAM']);
        $first->assertJson(['status' => 'created']);

        $original = CheckIn::where('guest_id', $guest->id)->firstOrFail();
        $original->forceFill(['checked_in_at' => now()->subMinutes(30)])->save();

        $second = $this->actingAs($owner)->postJson("/events/{$event->id}/checkin", ['code' => 'BUDI-FAM']);

        $second->assertOk()->assertJson(['status' => 'already', 'attended' => 1]);
        $this->assertSame(1, CheckIn::where('guest_id', $guest->id)->count());
        $this->assertSame('already', $second->json('status'));
        $this->assertSame(
            $original->fresh()->checked_in_at->format('H.i'),
            $second->json('time'),
            'Waktu check-in pertama harus dipertahankan.'
        );
    }

    public function test_manual_mark_by_guest_id(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $guest = $this->guest($event, 'Rina Kusuma', 'RINA-Q1X7');

        $this->actingAs($owner)
            ->postJson("/events/{$event->id}/checkin", ['guest_id' => $guest->id, 'method' => 'manual'])
            ->assertOk()
            ->assertJson(['status' => 'created', 'guest' => 'Rina Kusuma']);

        $this->assertDatabaseHas('check_ins', ['guest_id' => $guest->id, 'method' => 'manual']);
    }

    public function test_code_from_other_event_is_not_recognised(): void
    {
        [$ownerA, $eventA] = $this->ownerWithEvent();
        [, $eventB] = $this->ownerWithEvent();
        $guestB = $this->guest($eventB, 'Tamu B', 'GUEST-B1');

        $this->actingAs($ownerA)
            ->postJson("/events/{$eventA->id}/checkin", ['code' => 'GUEST-B1'])
            ->assertNotFound()
            ->assertJson(['message' => 'QR tidak dikenali.']);

        $this->assertDatabaseCount('check_ins', 0);
        $this->assertSame(0, CheckIn::where('guest_id', $guestB->id)->count());
    }

    public function test_guest_id_from_other_event_is_not_recognised(): void
    {
        [$ownerA, $eventA] = $this->ownerWithEvent();
        [, $eventB] = $this->ownerWithEvent();
        $guestB = $this->guest($eventB, 'Tamu B', 'GUEST-B1');

        $this->actingAs($ownerA)
            ->postJson("/events/{$eventA->id}/checkin", ['guest_id' => $guestB->id])
            ->assertNotFound();

        $this->assertDatabaseCount('check_ins', 0);
    }

    public function test_invitation_url_payload_is_accepted(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $guest = $this->guest($event, 'Budi Santoso', 'BUDI-FAM');
        $url = route('invitation.show', [$event->invitation_token, 'code' => 'BUDI-FAM']);

        $this->actingAs($owner)
            ->postJson("/events/{$event->id}/checkin", ['code' => $url])
            ->assertOk()
            ->assertJson(['status' => 'created']);

        $this->assertDatabaseHas('check_ins', ['guest_id' => $guest->id]);
    }

    public function test_missing_code_and_guest_id_is_rejected(): void
    {
        [$owner, $event] = $this->ownerWithEvent();

        $this->actingAs($owner)
            ->postJson("/events/{$event->id}/checkin", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_manual_search_finds_guests_and_marks_attended(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $present = $this->guest($event, 'Rina Kusuma', 'RINA-Q1X7');
        $this->guest($event, 'Andi Wijaya', 'ANDI-22');
        $this->guest($event, 'Budi Santoso', 'BUDI-FAM');
        $present->checkIns()->create(['event_id' => $event->id, 'method' => 'qr', 'checked_in_at' => now()]);

        $response = $this->actingAs($owner)->get("/events/{$event->id}/checkin?q=Kusuma");

        $response->assertOk()
            ->assertSee('Rina Kusuma')
            ->assertSee('Sudah hadir')
            ->assertDontSee('Andi Wijaya')
            ->assertDontSee('data-guest-id="'.$present->id.'"', false);

        $this->actingAs($owner)
            ->get("/events/{$event->id}/checkin?q=Andi")
            ->assertSee('Tandai Hadir')
            ->assertSee('RSVP: hadir');
    }

    public function test_manual_search_empty_state(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $this->guest($event, 'Budi Santoso', 'BUDI-FAM');

        $this->actingAs($owner)
            ->get("/events/{$event->id}/checkin?q=TidakAda")
            ->assertOk()
            ->assertSee('Tidak ada tamu dengan nama itu.');
    }

    public function test_status_endpoint_returns_counter_and_recent(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $guest = $this->guest($event, 'Budi Santoso', 'BUDI-FAM');
        $this->guest($event, 'Rina Kusuma', 'RINA-Q1X7', 'declined', 1);
        $guest->checkIns()->create(['event_id' => $event->id, 'method' => 'qr', 'checked_in_at' => now()]);

        $this->actingAs($owner)
            ->getJson("/events/{$event->id}/checkin/status")
            ->assertOk()
            ->assertJson([
                'attended' => 1,
                'total' => 2,
                'recent' => [['name' => 'Budi Santoso']],
            ]);
    }

    public function test_checkin_pages_are_isolated_per_owner(): void
    {
        [$ownerA, $eventA] = $this->ownerWithEvent();
        [$ownerB, $eventB] = $this->ownerWithEvent();
        $guestB = $this->guest($eventB, 'Tamu B', 'GUEST-B1');

        $this->actingAs($ownerA)->get("/events/{$eventB->id}/checkin")->assertNotFound();
        $this->actingAs($ownerA)->getJson("/events/{$eventB->id}/checkin/status")->assertNotFound();
        $this->actingAs($ownerA)->postJson("/events/{$eventB->id}/checkin", ['guest_id' => $guestB->id])->assertNotFound();

        // Event B guests never appear in event A's manual search.
        $this->actingAs($ownerA)->get("/events/{$eventA->id}/checkin?q=Tamu")->assertDontSee('Tamu B');
    }

    public function test_checkin_requires_login(): void
    {
        [, $event] = $this->ownerWithEvent();

        $this->get("/events/{$event->id}/checkin")->assertRedirect('/login');
        $this->postJson("/events/{$event->id}/checkin", ['code' => 'X'])->assertUnauthorized();
    }

    public function test_checkin_asset_is_served(): void
    {
        $this->get('/js/checkin.js')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript');
    }

    public function test_unique_index_blocks_duplicate_rows(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $guest = $this->guest($event, 'Budi Santoso', 'BUDI-FAM');

        $guest->checkIns()->create(['event_id' => $event->id, 'method' => 'qr', 'checked_in_at' => now()]);

        $this->expectException(UniqueConstraintViolationException::class);
        $guest->checkIns()->create(['event_id' => $event->id, 'method' => 'manual', 'checked_in_at' => now()]);
    }
}
