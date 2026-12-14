<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BranchStatsRouteRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_dead_branch_stats_route_is_not_registered(): void
    {
        $this->assertFalse(Route::has('api.branches.stats'));
    }

    public function test_branch_stats_url_returns_not_found_instead_of_a_server_error(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->get('/api/branches/stats')->assertNotFound();
    }

    public function test_sibling_ajax_routes_are_still_registered(): void
    {
        $this->assertTrue(Route::has('api.stats.monthly'));
        $this->assertTrue(Route::has('api.repairs.chart'));
    }
}
