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

    /**
     * The former sibling AJAX routes (api.stats.monthly, api.repairs.chart) were dead too and are removed,
     * see DeadDashboardAjaxRoutesRemovedTest; the working internal chart routes must stay.
     */
    public function test_sibling_chart_routes_are_still_registered(): void
    {
        $this->assertTrue(Route::has('internal.repairs.monthly'));
        $this->assertTrue(Route::has('internal.cartridges.monthly'));
    }
}
