<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_redirects_authenticated_root_to_dashboard(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/');

        $response->assertRedirect('/dashboard');
    }

    public function test_template_catalog_shows_event_compatibility_per_template(): void
    {
        $this->actingAs(User::factory()->create())->get('/templates')
            ->assertOk()
            ->assertSee('Cocok untuk:')
            ->assertSee('Konser')
            ->assertSee('Pernikahan')
            ->assertSee('Lainnya')
            ->assertDontSee('Semua template bisa dipakai');
    }

    public function test_guest_root_serves_business_landing_page(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Satu ruang untuk cerita di')
            ->assertSee('Buat ruang event')
            ->assertSee('Jenis event')
            ->assertSee('Foto tamu')
            ->assertDontSee('Undangan digital pernikahan');
    }
}
