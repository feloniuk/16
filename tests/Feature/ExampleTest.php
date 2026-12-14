<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The root URL has no page of its own: guests are sent to the login form.
     */
    public function test_the_application_redirects_guests_from_root_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('login'));

        $this->followingRedirects()->get('/')->assertStatus(200);
    }

    /**
     * Authenticated users are sent from the root URL to the dashboard.
     */
    public function test_the_application_redirects_authenticated_users_from_root_to_dashboard(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $response = $this->actingAs($user)->get('/');

        $response->assertRedirect(route('dashboard'));
    }
}
