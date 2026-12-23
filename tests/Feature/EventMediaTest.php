<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Media;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EventMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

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

    private function media(Event $event, string $status = 'pending', ?Guest $guest = null): Media
    {
        $path = 'media/event-'.$event->id.'/'.uniqid('photo-').'.jpg';
        Storage::disk('local')->put($path, 'fake-image-bytes');

        return $event->media()->create([
            'guest_id' => $guest?->id,
            'path' => $path,
            'status' => $status,
        ]);
    }

    public function test_owner_sees_all_statuses_in_index(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $guest = $event->guests()->create(['name' => 'Budi Santoso', 'unique_code' => 'BUDI-FAM']);
        $this->media($event, 'pending', $guest);
        $this->media($event, 'approved', $guest);
        $this->media($event, 'rejected', $guest);

        $response = $this->actingAs($owner)->get("/events/{$event->id}/media");

        $response->assertOk()
            ->assertSee('Foto Event')
            ->assertSee('Budi Santoso')
            ->assertSee('Menunggu')
            ->assertSee('Disetujui')
            ->assertSee('Ditolak')
            ->assertViewHas('counts', fn (array $c) => $c['semua'] === 3
                && $c['pending'] === 1
                && $c['approved'] === 1
                && $c['rejected'] === 1);
    }

    public function test_status_filter_narrows_the_queue(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $pending = $this->media($event, 'pending');
        $approved = $this->media($event, 'approved');

        $this->actingAs($owner)
            ->get("/events/{$event->id}/media?status=pending")
            ->assertOk()
            ->assertViewHas('filter', 'pending')
            ->assertViewHas('media', fn ($items) => $items->count() === 1
                && $items->first()->id === $pending->id);

        $this->actingAs($owner)
            ->get("/events/{$event->id}/media?status=bogus")
            ->assertViewHas('filter', 'semua');

        $this->assertNotNull($approved->fresh());
    }

    public function test_owner_can_approve_and_reject(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $item = $this->media($event, 'pending');

        $this->actingAs($owner)
            ->patch("/events/{$event->id}/media/{$item->id}/approve")
            ->assertRedirect("/events/{$event->id}/media")
            ->assertSessionHas('status', 'Foto disetujui.');
        $this->assertSame('approved', $item->fresh()->status);

        $this->actingAs($owner)
            ->patch("/events/{$event->id}/media/{$item->id}/reject")
            ->assertRedirect("/events/{$event->id}/media")
            ->assertSessionHas('status', 'Foto ditolak.');
        $this->assertSame('rejected', $item->fresh()->status);
    }

    public function test_approving_twice_is_idempotent(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $item = $this->media($event, 'approved');

        $this->actingAs($owner)
            ->patch("/events/{$event->id}/media/{$item->id}/approve")
            ->assertRedirect("/events/{$event->id}/media");

        $this->assertSame('approved', $item->fresh()->status);
        $this->assertSame(1, Media::count());
    }

    public function test_delete_removes_row_and_private_file(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $item = $this->media($event, 'pending');
        $path = $item->path;
        Storage::disk('local')->assertExists($path);

        $this->actingAs($owner)
            ->delete("/events/{$event->id}/media/{$item->id}")
            ->assertRedirect("/events/{$event->id}/media")
            ->assertSessionHas('status', 'Foto dihapus.');

        $this->assertDatabaseMissing('media', ['id' => $item->id]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_owner_can_preview_own_media_only(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $item = $this->media($event, 'pending');

        $this->actingAs($owner)
            ->get("/events/{$event->id}/media/{$item->id}")
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        // A pending file must not be reachable through the public storage path either.
        $public = $this->get('/storage/'.$item->path);
        $this->assertContains($public->status(), [403, 404], 'Foto pending tidak boleh tersaji publik');
    }

    public function test_media_is_owner_isolated(): void
    {
        [$ownerA, $eventA] = $this->ownerWithEvent();
        [$ownerB, $eventB] = $this->ownerWithEvent();
        $itemB = $this->media($eventB, 'pending');

        $this->actingAs($ownerA)->get("/events/{$eventB->id}/media")->assertNotFound();
        $this->actingAs($ownerA)->get("/events/{$eventB->id}/media/{$itemB->id}")->assertNotFound();
        $this->actingAs($ownerA)->patch("/events/{$eventB->id}/media/{$itemB->id}/approve")->assertNotFound();
        $this->actingAs($ownerA)->delete("/events/{$eventB->id}/media/{$itemB->id}")->assertNotFound();

        // Cross-event id swap: own event path but someone else's media id.
        $this->actingAs($ownerA)
            ->patch("/events/{$eventA->id}/media/{$itemB->id}/approve")
            ->assertNotFound();

        $this->assertSame('pending', $itemB->fresh()->status);
        $this->assertDatabaseHas('media', ['id' => $itemB->id]);
    }

    public function test_media_pages_require_login(): void
    {
        [, $event] = $this->ownerWithEvent();
        $item = $this->media($event, 'pending');

        $this->get("/events/{$event->id}/media")->assertRedirect('/login');
        $this->get("/events/{$event->id}/media/{$item->id}")->assertRedirect('/login');
        $this->patch("/events/{$event->id}/media/{$item->id}/approve")->assertRedirect('/login');
        $this->delete("/events/{$event->id}/media/{$item->id}")->assertRedirect('/login');
    }

    public function test_delete_refuses_unsafe_path_outside_event_folder(): void
    {
        [$owner, $event] = $this->ownerWithEvent();

        // A tampered row pointing at another event's file must not delete it.
        $foreign = 'media/event-999/important.jpg';
        Storage::disk('local')->put($foreign, 'keep-me');

        $item = $event->media()->create(['path' => $foreign, 'status' => 'pending']);

        $this->actingAs($owner)
            ->delete("/events/{$event->id}/media/{$item->id}")
            ->assertRedirect("/events/{$event->id}/media");

        Storage::disk('local')->assertExists($foreign);
        $this->assertDatabaseMissing('media', ['id' => $item->id]);
    }

    public function test_traversal_path_is_not_served(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $item = $event->media()->create(['path' => 'media/event-'.$event->id.'/../../.env', 'status' => 'pending']);

        $this->actingAs($owner)
            ->get("/events/{$event->id}/media/{$item->id}")
            ->assertNotFound();
    }

    public function test_uploaded_guest_photo_shows_up_as_pending_for_owner(): void
    {
        [$owner, $event] = $this->ownerWithEvent();

        $this->post("/u/{$event->invitation_token}/photos", [
            'photo' => UploadedFile::fake()->image('tamu.jpg'),
        ])->assertRedirect();

        $item = Media::firstOrFail();
        $this->assertSame('pending', $item->status);
        $this->assertStringStartsWith('media/event-'.$event->id.'/', $item->path);
        Storage::disk('local')->assertExists($item->path);

        $this->actingAs($owner)
            ->get("/events/{$event->id}/media?status=pending")
            ->assertOk()
            ->assertViewHas('media', fn ($items) => $items->count() === 1);
    }

    public function test_pending_media_is_not_exposed_on_the_public_invitation_page(): void
    {
        [, $event] = $this->ownerWithEvent();
        $item = $this->media($event, 'pending');

        $this->get("/u/{$event->invitation_token}")
            ->assertOk()
            ->assertDontSee($item->path)
            ->assertDontSee('/media/'.$item->id);
    }

    public function test_delete_keeps_metadata_and_reports_error_when_local_storage_refuses_delete(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $item = $this->media($event, 'pending');

        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->with($item->path)->once()->andReturnTrue();
        $disk->shouldReceive('delete')->with($item->path)->once()->andReturnFalse();
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $this->actingAs($owner)
            ->delete("/events/{$event->id}/media/{$item->id}")
            ->assertRedirect("/events/{$event->id}/media")
            ->assertSessionHas('error', 'Foto belum dihapus karena file lokal gagal dihapus. Coba lagi.');

        $this->assertDatabaseHas('media', ['id' => $item->id, 'path' => $item->path]);
    }

    public function test_event_delete_keeps_event_and_media_when_local_storage_refuses_delete(): void
    {
        [$owner, $event] = $this->ownerWithEvent();
        $item = $this->media($event, 'pending');

        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->with($item->path)->once()->andReturnTrue();
        $disk->shouldReceive('delete')->with($item->path)->once()->andReturnFalse();
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $this->actingAs($owner)
            ->delete("/events/{$event->id}")
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', 'Event belum dihapus karena file lokal gagal dihapus. Coba lagi.');

        $this->assertDatabaseHas('events', ['id' => $event->id]);
        $this->assertDatabaseHas('media', ['id' => $item->id, 'path' => $item->path]);
    }
}
