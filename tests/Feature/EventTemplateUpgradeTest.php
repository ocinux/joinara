<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventTemplateUpgradeTest extends TestCase
{
    use RefreshDatabase;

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
