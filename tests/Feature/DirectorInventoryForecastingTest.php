<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CartridgeReplacement;
use App\Models\RoomInventory;
use App\Models\User;
use App\Models\WarehouseMovement;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The forecasting page groups cartridge replacements and stock issues by month in PHP,
 * so it renders on SQLite as well as on MySQL.
 */
class DirectorInventoryForecastingTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    private Branch $branch;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-01-15 10:00:00');
        $this->branch = Branch::factory()->create(['name' => 'Поліклініка']);
        Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID, 'name' => 'Склад']);
        $this->director = User::factory()->create(['role' => 'director', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeCartridgeReplacement(string $replacementDate, int $count = 1): void
    {
        for ($i = 0; $i < $count; $i++) {
            CartridgeReplacement::create([
                'user_telegram_id' => 12345,
                'branch_id' => $this->branch->id,
                'room_number' => '101',
                'printer_info' => 'HP LaserJet',
                'cartridge_type' => 'HP 85A',
                'replacement_date' => $replacementDate,
            ]);
        }
    }

    private function makeWarehouseItem(string $category, int $quantity = 100): RoomInventory
    {
        return RoomInventory::create([
            'admin_telegram_id' => 0,
            'branch_id' => self::WAREHOUSE_BRANCH_ID,
            'room_number' => 'Склад',
            'equipment_type' => 'Товар '.$category,
            'inventory_number' => 'INV-'.uniqid(),
            'quantity' => $quantity,
            'min_quantity' => 1,
            'unit' => 'шт',
            'category' => $category,
        ]);
    }

    private function makeMovement(RoomInventory $item, string $type, int $quantity, string $operationDate): void
    {
        WarehouseMovement::create([
            'user_id' => $this->director->id,
            'inventory_id' => $item->id,
            'type' => $type,
            'quantity' => $quantity,
            'balance_after' => $item->quantity,
            'operation_date' => $operationDate,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function monthLabels(string ...$months): array
    {
        return array_map(fn (string $month): string => Carbon::parse($month)->translatedFormat('M Y'), $months);
    }

    public function test_cartridges_are_counted_per_month_across_the_year_boundary(): void
    {
        $this->makeCartridgeReplacement('2026-09-10');
        $this->makeCartridgeReplacement('2026-11-10');
        $this->makeCartridgeReplacement('2026-12-31', 2);
        $this->makeCartridgeReplacement('2027-01-02', 3);

        $response = $this->actingAs($this->director)->get(route('director-inventory.forecasting'));

        $response->assertOk();
        $response->assertViewHas('cartridgeChartLabels', $this->monthLabels('2026-10-01', '2026-11-01', '2026-12-01', '2027-01-01'));
        $response->assertViewHas('cartridgeChartData', [0, 1, 2, 3]);
        $response->assertViewHas('cartridgeForecast', ['avg' => 2.0, 'trend' => 1.5, 'projection' => 2.8]);
        $response->assertViewHas('stats', fn (array $stats): bool => $stats['total_cartridges'] === 6
            && $stats['avg_monthly_cartridges'] === 2.0
            && $stats['cartridge_trend'] === 1.5
            && $stats['cartridge_projection'] === 2.8);
        $response->assertViewHas('forecastData', [2, 2, 2, 2, 2, 2]);
    }

    public function test_issued_quantities_are_summed_per_month_and_category(): void
    {
        $detergent = $this->makeWarehouseItem('миючі засоби');
        $stationery = $this->makeWarehouseItem('канцелярські товари');

        $this->makeMovement($detergent, 'issue', -7, '2026-09-20');
        $this->makeMovement($detergent, 'issue', -5, '2026-12-20');
        $this->makeMovement($stationery, 'issue', -4, '2026-12-28');
        $this->makeMovement($detergent, 'issue', -3, '2027-01-05');
        $this->makeMovement($detergent, 'writeoff', -2, '2027-01-06');
        $this->makeMovement($detergent, 'receipt', 100, '2027-01-07');

        $response = $this->actingAs($this->director)->get(route('director-inventory.forecasting'));

        $response->assertOk();
        $response->assertViewHas('chartMonthLabels', $this->monthLabels('2026-10-01', '2026-11-01', '2026-12-01', '2027-01-01'));
        $response->assertViewHas('categoryDatasets', function (array $datasets): bool {
            return array_column($datasets, 'data', 'label') === [
                'миючі засоби' => [0, 0, 5, 5],
                'канцелярські товари' => [0, 0, 4, 0],
            ];
        });
        $response->assertViewHas('stats', fn (array $stats): bool => (int) $stats['total_issued'] === 14);
    }

    public function test_longer_period_widens_the_month_range(): void
    {
        $this->makeCartridgeReplacement('2026-08-15', 2);
        $this->makeCartridgeReplacement('2027-01-02');

        $response = $this->actingAs($this->director)->get(route('director-inventory.forecasting', ['period' => 6]));

        $response->assertOk();
        $response->assertViewHas('cartridgeChartData', [0, 2, 0, 0, 0, 0, 1]);
        $response->assertViewHas('stats', fn (array $stats): bool => $stats['total_cartridges'] === 3);
    }

    public function test_page_renders_without_any_data(): void
    {
        $response = $this->actingAs($this->director)->get(route('director-inventory.forecasting'));

        $response->assertOk();
        $response->assertViewHas('cartridgeChartData', [0, 0, 0, 0]);
        $response->assertViewHas('categoryDatasets', []);
        $response->assertViewHas('cartridgeForecast', ['avg' => 0, 'trend' => 0, 'projection' => 0]);
    }

    public function test_warehouse_keeper_cannot_open_forecasting(): void
    {
        $keeper = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true]);

        $this->actingAs($keeper)->get(route('director-inventory.forecasting'))->assertForbidden();
    }
}
