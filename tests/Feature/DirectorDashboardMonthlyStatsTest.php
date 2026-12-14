<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\RepairRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * The director dashboard groups repair requests by month in PHP, so it renders on SQLite as well as on MySQL.
 */
class DirectorDashboardMonthlyStatsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create(['name' => 'Поліклініка']);
        Carbon::setTestNow('2027-01-15 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeDirector(): User
    {
        return User::factory()->create(['role' => 'director', 'is_active' => true]);
    }

    private function makeRepairCreatedAt(string $createdAt, int $count = 1): void
    {
        for ($i = 0; $i < $count; $i++) {
            $repair = new RepairRequest([
                'user_telegram_id' => 12345,
                'branch_id' => $this->branch->id,
                'room_number' => '101',
                'description' => 'Не друкує принтер',
                'status' => 'нова',
            ]);
            $repair->created_at = Carbon::parse($createdAt);
            $repair->updated_at = Carbon::parse($createdAt);
            $repair->save();
        }
    }

    public function test_monthly_repairs_are_counted_per_month_across_the_year_boundary(): void
    {
        $this->makeRepairCreatedAt('2026-07-10 09:00:00');
        $this->makeRepairCreatedAt('2026-11-20 12:00:00', 2);
        $this->makeRepairCreatedAt('2026-12-31 23:30:00');
        $this->makeRepairCreatedAt('2027-01-01 00:30:00', 3);

        $response = $this->actingAs($this->makeDirector())->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewIs('dashboard.director');
        $response->assertViewHas('monthlyRepairs', function (Collection $monthlyRepairs): bool {
            return $monthlyRepairs->map(fn (object $row): array => [$row->year, $row->month, $row->count])->all() === [
                [2026, 11, 2],
                [2026, 12, 1],
                [2027, 1, 3],
            ];
        });
        $response->assertViewHas('totalStats', fn (array $totalStats): bool => $totalStats['total_repairs'] === 7);
        $response->assertViewHas('monthlyStats', fn (array $monthlyStats): bool => $monthlyStats['repairs_this_month'] === 3
            && $monthlyStats['repairs_last_month'] === 1);
    }

    public function test_six_month_window_starts_at_the_same_moment_six_months_ago(): void
    {
        $this->makeRepairCreatedAt('2026-07-15 09:59:59');
        $this->makeRepairCreatedAt('2026-07-15 10:00:00');

        $response = $this->actingAs($this->makeDirector())->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewHas('monthlyRepairs', fn (Collection $monthlyRepairs): bool => $monthlyRepairs->count() === 1
            && $monthlyRepairs->first()->year === 2026
            && $monthlyRepairs->first()->month === 7
            && $monthlyRepairs->first()->count === 1);
    }

    public function test_dashboard_renders_without_any_repairs(): void
    {
        $response = $this->actingAs($this->makeDirector())->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewHas('monthlyRepairs', fn (Collection $monthlyRepairs): bool => $monthlyRepairs->isEmpty());
    }

    public function test_chart_labels_and_data_are_rendered_in_month_order(): void
    {
        $this->makeRepairCreatedAt('2026-12-31 23:30:00', 4);
        $this->makeRepairCreatedAt('2027-01-02 08:00:00', 2);

        $response = $this->actingAs($this->makeDirector())->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('data: [4,2]', false);
    }

    public function test_director_dashboard_pdf_downloads(): void
    {
        $this->makeRepairCreatedAt('2026-12-31 23:30:00');

        $response = $this->actingAs($this->makeDirector())->get(route('director.export.pdf'));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('filename=director_dashboard_', (string) $response->headers->get('content-disposition'));
    }

    public function test_admin_dashboard_is_not_the_director_one(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertViewMissing('monthlyRepairs');
    }
}
