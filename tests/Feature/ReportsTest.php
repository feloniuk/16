<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CartridgeReplacement;
use App\Models\RepairRequest;
use App\Models\RoomInventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    /**
     * @return array<string, array{0: string}>
     */
    public static function reportRoutes(): array
    {
        return [
            'index' => ['reports.index'],
            'repairs' => ['reports.repairs'],
            'cartridges' => ['reports.cartridges'],
            'inventory' => ['reports.inventory'],
        ];
    }

    private function makeUser(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function makeRepair(Branch $branch, string $status, string $createdAt, string $description = 'Не працює'): RepairRequest
    {
        $repair = RepairRequest::create([
            'user_telegram_id' => 12345,
            'branch_id' => $branch->id,
            'room_number' => '101',
            'description' => $description,
            'status' => $status,
        ]);
        $repair->forceFill(['created_at' => $createdAt])->save();

        return $repair;
    }

    private function makeCartridge(Branch $branch, string $type, string $date): CartridgeReplacement
    {
        return CartridgeReplacement::create([
            'user_telegram_id' => 12345,
            'branch_id' => $branch->id,
            'room_number' => '202',
            'printer_info' => 'HP LaserJet',
            'cartridge_type' => $type,
            'replacement_date' => $date,
        ]);
    }

    private function makeEquipment(int $branchId, string $type, ?string $brand = null): RoomInventory
    {
        return RoomInventory::create([
            'admin_telegram_id' => 0,
            'branch_id' => $branchId,
            'room_number' => '1',
            'equipment_type' => $type,
            'brand' => $brand,
            'quantity' => 1,
            'unit' => 'шт',
        ]);
    }

    #[DataProvider('reportRoutes')]
    public function test_report_pages_render_without_data(string $routeName): void
    {
        $this->actingAs($this->makeUser())->get(route($routeName))->assertOk();
    }

    #[DataProvider('reportRoutes')]
    public function test_report_pages_require_login(string $routeName): void
    {
        $this->get(route($routeName))->assertRedirect(route('login'));
    }

    #[DataProvider('reportRoutes')]
    public function test_report_pages_render_for_director(string $routeName): void
    {
        $this->actingAs($this->makeUser('director'))->get(route($routeName))->assertOk();
    }

    #[DataProvider('reportRoutes')]
    public function test_report_pages_are_forbidden_for_warehouse_keeper(string $routeName): void
    {
        $this->actingAs($this->makeUser('warehouse_keeper'))->get(route($routeName))->assertForbidden();
    }

    public function test_export_is_forbidden_for_warehouse_keeper_and_inactive_admin(): void
    {
        $this->actingAs($this->makeUser('warehouse_keeper'))
            ->get(route('reports.export', ['type' => 'repairs']))
            ->assertForbidden();

        $inactiveAdmin = User::factory()->create(['role' => 'admin', 'is_active' => false]);
        $this->actingAs($inactiveAdmin)->get(route('reports.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_menu_shows_reports_link_only_to_admin_and_director(): void
    {
        $link = 'href="'.route('reports.index').'"';

        $this->actingAs($this->makeUser('admin'))->get(route('reports.index'))
            ->assertOk()->assertSee($link, false)->assertSee('Звіти');
        $this->actingAs($this->makeUser('director'))->get(route('reports.index'))
            ->assertOk()->assertSee($link, false);
        $this->actingAs($this->makeUser('warehouse_keeper'))->get(route('warehouse.index'))
            ->assertOk()->assertDontSee($link, false);
    }

    public function test_index_links_to_every_report(): void
    {
        $this->actingAs($this->makeUser('director'))->get(route('reports.index'))
            ->assertOk()
            ->assertSee(route('reports.repairs'), false)
            ->assertSee(route('reports.cartridges'), false)
            ->assertSee(route('reports.inventory'), false);
    }

    public function test_repairs_report_counts_by_status_branch_and_period(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $first = Branch::factory()->create(['name' => 'Перша філія']);
        $second = Branch::factory()->create(['name' => 'Друга філія']);

        $this->makeRepair($first, 'нова', '2026-12-10 09:00:00', 'Не друкує принтер');
        $this->makeRepair($first, 'виконана', '2026-12-11 23:30:00');
        $this->makeRepair($second, 'в_роботі', '2026-12-11 10:00:00');
        $this->makeRepair($second, 'нова', '2026-10-01 10:00:00', 'Стара заявка поза періодом');

        $response = $this->actingAs($this->makeUser())->get(route('reports.repairs'));

        $response->assertOk();
        $response->assertViewHas('stats', ['total' => 3, 'new' => 1, 'in_progress' => 1, 'completed' => 1]);
        $response->assertViewHas('branchStats', fn (Collection $stats): bool => $stats['Перша філія']['total'] === 2
            && $stats['Перша філія']['completed'] === 1
            && $stats['Друга філія']['in_progress'] === 1);
        $response->assertViewHas('dailyStats', fn (Collection $stats): bool => $stats->all() === ['2026-12-11' => 2, '2026-12-10' => 1]);
        $response->assertSee('Не друкує принтер');
        $response->assertDontSee('Стара заявка поза періодом');
        $response->assertSee('11.12.2026');
    }

    public function test_repairs_report_filters_by_branch_and_explicit_dates_inclusive(): void
    {
        $first = Branch::factory()->create(['name' => 'Перша філія']);
        $second = Branch::factory()->create(['name' => 'Друга філія']);

        $this->makeRepair($first, 'нова', '2026-03-01 00:00:00');
        $this->makeRepair($first, 'нова', '2026-03-05 23:59:00');
        $this->makeRepair($first, 'нова', '2026-03-06 00:00:01');
        $this->makeRepair($second, 'нова', '2026-03-03 12:00:00');

        $response = $this->actingAs($this->makeUser())->get(route('reports.repairs', [
            'date_from' => '2026-03-01',
            'date_to' => '2026-03-05',
            'branch_id' => $first->id,
        ]));

        $response->assertOk();
        $response->assertViewHas('stats', fn (array $stats): bool => $stats['total'] === 2);
        $response->assertViewHas('branchId', $first->id);
    }

    public function test_repairs_report_shows_only_the_latest_fifty_records(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $branch = Branch::factory()->create();

        foreach (range(1, 52) as $number) {
            $this->makeRepair($branch, 'нова', '2026-12-13 10:00:00');
        }

        $response = $this->actingAs($this->makeUser())->get(route('reports.repairs'));

        $response->assertOk();
        $response->assertViewHas('recentRepairs', fn (Collection $repairs): bool => $repairs->count() === 50);
        $response->assertSee('Показано 50 з 52');
    }

    public function test_invalid_filter_redirects_with_ukrainian_errors(): void
    {
        $admin = $this->makeUser();

        $this->actingAs($admin)->get(route('reports.repairs', ['date_from' => '2026-03-10', 'date_to' => '2026-03-01']))
            ->assertRedirect(route('reports.index'))
            ->assertSessionHasErrors(['date_to' => 'Дата кінця періоду не може бути раніше за дату початку']);

        $this->actingAs($admin)->from(route('reports.cartridges'))
            ->get(route('reports.cartridges', ['branch_id' => 999, 'date_from' => 'вчора']))
            ->assertRedirect(route('reports.cartridges'))
            ->assertSessionHasErrors(['branch_id' => 'Філію не знайдено', 'date_from']);
    }

    public function test_cartridges_report_counts_by_type_branch_and_day(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $first = Branch::factory()->create(['name' => 'Перша філія']);
        $second = Branch::factory()->create(['name' => 'Друга філія']);

        $this->makeCartridge($first, 'HP 85A', '2026-12-14');
        $this->makeCartridge($first, 'HP 85A', '2026-11-14');
        $this->makeCartridge($second, 'Canon 725', '2026-12-01');
        $this->makeCartridge($second, 'Canon 725', '2026-11-13');

        $response = $this->actingAs($this->makeUser())->get(route('reports.cartridges'));

        $response->assertOk();
        $response->assertViewHas('total', 3);
        $response->assertViewHas('typeStats', fn (Collection $stats): bool => $stats->all() === ['HP 85A' => 2, 'Canon 725' => 1]);
        $response->assertViewHas('branchStats', fn (Collection $stats): bool => $stats->all() === ['Перша філія' => 2, 'Друга філія' => 1]);
        $response->assertViewHas('dailyStats', fn (Collection $stats): bool => $stats->keys()->all() === ['2026-12-14', '2026-12-01', '2026-11-14']);
        $response->assertSee('HP LaserJet');

        $this->actingAs($this->makeUser())->get(route('reports.cartridges', ['branch_id' => $second->id]))
            ->assertOk()
            ->assertViewHas('total', 1);
    }

    public function test_inventory_report_excludes_warehouse_stock(): void
    {
        $branch = Branch::factory()->create(['name' => 'Перша філія']);
        Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID, 'name' => 'Склад']);

        $this->makeEquipment($branch->id, 'Принтер', 'HP');
        $this->makeEquipment($branch->id, 'Принтер', 'HP');
        $this->makeEquipment($branch->id, 'Монітор', '');
        $this->makeEquipment(self::WAREHOUSE_BRANCH_ID, 'Мило рідке', 'Складський бренд');

        $response = $this->actingAs($this->makeUser())->get(route('reports.inventory'));

        $response->assertOk();
        $response->assertViewHas('total', 3);
        $response->assertViewHas('typeStats', fn (Collection $stats): bool => $stats->map(fn ($count): int => (int) $count)->all() === ['Принтер' => 2, 'Монітор' => 1]);
        $response->assertViewHas('brandStats', fn (Collection $stats): bool => $stats->map(fn ($count): int => (int) $count)->all() === ['HP' => 2]);
        $response->assertViewHas('branchStats', fn (Collection $stats): bool => $stats->count() === 1
            && $stats->first() === ['branch_id' => $branch->id, 'name' => 'Перша філія', 'total' => 3, 'types' => 2]);
        $response->assertSee(route('branches.show', $branch), false);
        $response->assertDontSee('Мило рідке');
    }

    public function test_inventory_report_survives_equipment_of_a_missing_branch(): void
    {
        $this->makeEquipment(404, 'Сканер');

        $this->actingAs($this->makeUser())->get(route('reports.inventory'))
            ->assertOk()
            ->assertSee('Без філії');
    }

    public function test_repairs_export_downloads_filtered_csv_with_ukrainian_header(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $branch = Branch::factory()->create(['name' => 'Перша філія']);
        $this->makeRepair($branch, 'нова', '2026-12-10 09:00:00', 'Не друкує принтер');
        $this->makeRepair($branch, 'нова', '2026-01-10 09:00:00', 'Стара заявка');

        $response = $this->actingAs($this->makeUser())->get(route('reports.export', ['type' => 'repairs']));

        $response->assertOk();
        $response->assertDownload('repairs_report_2026-12-14.csv');
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('ID;Філія;Кабінет;Опис', $content);
        $this->assertStringContainsString('Не друкує принтер', $content);
        $this->assertStringContainsString('Перша філія', $content);
        $this->assertStringNotContainsString('Стара заявка', $content);
    }

    public function test_cartridges_and_inventory_exports_download_csv(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $branch = Branch::factory()->create(['name' => 'Перша філія']);
        $this->makeCartridge($branch, 'HP 85A', '2026-12-01');
        $this->makeEquipment($branch->id, 'Принтер', 'HP');
        $this->makeEquipment(self::WAREHOUSE_BRANCH_ID, 'Мило рідке');
        $admin = $this->makeUser();

        $cartridges = $this->actingAs($admin)->get(route('reports.export', ['type' => 'cartridges']));
        $cartridges->assertOk()->assertDownload('cartridges_report_2026-12-14.csv');
        $cartridgesCsv = $cartridges->streamedContent();
        $this->assertStringContainsString('HP 85A', $cartridgesCsv);
        $this->assertStringContainsString('01.12.2026', $cartridgesCsv);

        $inventory = $this->actingAs($admin)->get(route('reports.export', ['type' => 'inventory']));
        $inventory->assertOk()->assertDownload('inventory_report_2026-12-14.csv');
        $inventoryCsv = $inventory->streamedContent();
        $this->assertStringContainsString('Принтер;HP', $inventoryCsv);
        $this->assertStringNotContainsString('Мило рідке', $inventoryCsv);
    }

    public function test_export_of_an_unknown_type_is_not_found(): void
    {
        $this->actingAs($this->makeUser())->get(route('reports.export', ['type' => 'salaries']))->assertNotFound();
    }
}
