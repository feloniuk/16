<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * /api/stats/monthly and /api/repairs/chart-data pointed at controller methods that never existed and had no caller.
 */
class DeadDashboardAjaxRoutesRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_dead_ajax_routes_are_not_registered(): void
    {
        $this->assertFalse(Route::has('api.stats.monthly'));
        $this->assertFalse(Route::has('api.repairs.chart'));
    }

    public function test_dead_ajax_urls_return_not_found_instead_of_a_server_error(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->get('/api/stats/monthly')->assertNotFound();
        $this->actingAs($admin)->get('/api/repairs/chart-data')->assertNotFound();
    }

    public function test_the_working_internal_monthly_routes_are_still_registered(): void
    {
        $this->assertTrue(Route::has('internal.repairs.monthly'));
        $this->assertTrue(Route::has('internal.cartridges.monthly'));
    }
}
