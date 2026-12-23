<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventTemplateUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_storage_settings_are_owner_scoped_and_csrf_protected(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $event = $owner->events()->create([
            'name' => 'Event Owner',
            'starts_at' => '2027-02-14 10:00:00',
        ]);

        $this->actingAs($other)->get("/events/{$event->id}/storage")->assertNotFound();
        $this->actingAs($other)->patch("/events/{$event->id}/storage", ['storage_provider' => 'local'])->assertNotFound();

        $this->actingAs($owner)->get("/events/{$event->id}/storage")
            ->assertOk()
            ->assertSee('name="_token"', false);
        $this->actingAs($owner)->patch("/events/{$event->id}/storage", ['storage_provider' => 'google-drive'])
            ->assertSessionHasErrors('storage_provider');
    }

    public function test_legacy_concert_edit_without_template_gets_compatible_fallback(): void
    {
        $owner = User::factory()->create();
        $event = $owner->events()->create([
            'name' => 'Legacy Concert',
            'event_type' => 'concert',
            'template_key' => 'sagara',
            'storage_provider' => 'local',
            'starts_at' => '2027-02-14 10:00:00',
        ]);

        $this->actingAs($owner)->put("/events/{$event->id}", [
            'name' => $event->name,
            'event_type' => 'concert',
            'starts_at' => '2027-02-14 10:00:00',
            'storage_provider' => 'local',
        ])->assertRedirect("/events/{$event->id}");

        $this->assertDatabaseHas('events', ['id' => $event->id, 'event_type' => 'concert', 'template_key' => 'gema']);
    }
}
