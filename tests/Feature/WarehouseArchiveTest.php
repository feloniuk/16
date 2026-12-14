<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\RoomInventory;
use App\Models\User;
use App\Models\WarehouseItem;
use App\Services\WarehouseIssueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseArchiveTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    protected function setUp(): void
    {
        parent::setUp();

        Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID]);
    }

    private function makeUser(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function makeWarehouseItem(string $equipmentType, int $quantity = 5, bool $archived = false): RoomInventory
    {
        return RoomInventory::create([
            'admin_telegram_id' => 0,
            'branch_id' => self::WAREHOUSE_BRANCH_ID,
            'room_number' => 'Склад',
            'equipment_type' => $equipmentType,
            'inventory_number' => 'WH-'.fake()->unique()->numerify('######'),
            'quantity' => $quantity,
            'unit' => 'шт',
            'archived_at' => $archived ? now() : null,
        ]);
    }

    public function test_keeper_archives_every_row_of_a_name_even_with_stock(): void
    {
        $keeper = $this->makeUser('warehouse_keeper');
        $first = $this->makeWarehouseItem('Папір А4', 5);
        $second = $this->makeWarehouseItem('Папір А4', 0);
        $other = $this->makeWarehouseItem('Скріпки', 2);

        $response = $this->actingAs($keeper)->post(route('warehouse.archive-by-name'), [
            'equipment_type' => 'Папір А4',
        ]);

        $response->assertRedirect(route('warehouse.index'));
        $response->assertSessionHas('success');
        $this->assertNotNull($first->fresh()->archived_at);
        $this->assertNotNull($second->fresh()->archived_at);
        $this->assertNull($other->fresh()->archived_at);
        $this->assertSame(5, $first->fresh()->quantity);
    }

    public function test_archive_does_not_touch_same_name_outside_the_warehouse(): void
    {
        $branch = Branch::factory()->create();
        $this->makeWarehouseItem('Монітор');
        $branchItem = RoomInventory::create([
            'admin_telegram_id' => 0,
            'branch_id' => $branch->id,
            'room_number' => '101',
            'equipment_type' => 'Монітор',
            'inventory_number' => 'INV-1',
        ]);

        $this->actingAs($this->makeUser('admin'))->post(route('warehouse.archive-by-name'), [
            'equipment_type' => 'Монітор',
        ]);

        $this->assertNull($branchItem->fresh()->archived_at);
    }

    public function test_archiving_unknown_name_reports_an_error(): void
    {
        $response = $this->actingAs($this->makeUser('admin'))
            ->from(route('warehouse.index'))
            ->post(route('warehouse.archive-by-name'), ['equipment_type' => 'Немає такого']);

        $response->assertRedirect(route('warehouse.index'));
        $response->assertSessionHas('error');
    }

    public function test_archive_requires_equipment_type(): void
    {
        $response = $this->actingAs($this->makeUser('admin'))->post(route('warehouse.archive-by-name'), []);

        $response->assertSessionHasErrors(['equipment_type']);
    }

    public function test_director_cannot_archive(): void
    {
        $item = $this->makeWarehouseItem('Папір А4');

        $response = $this->actingAs($this->makeUser('director'))->post(route('warehouse.archive-by-name'), [
            'equipment_type' => 'Папір А4',
        ]);

        $response->assertForbidden();
        $this->assertNull($item->fresh()->archived_at);
    }

    public function test_restore_brings_the_name_back(): void
    {
        $item = $this->makeWarehouseItem('Папір А4', 5, archived: true);

        $response = $this->actingAs($this->makeUser('warehouse_keeper'))
            ->from(route('warehouse.index', ['archived' => 1]))
            ->post(route('warehouse.restore-by-name'), ['equipment_type' => 'Папір А4']);

        $response->assertSessionHas('success');
        $this->assertNull($item->fresh()->archived_at);
    }

    public function test_index_hides_archived_names_and_archive_tab_shows_only_them(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeWarehouseItem('Активний товар');
        $this->makeWarehouseItem('Архівний товар', 3, archived: true);

        $active = $this->actingAs($admin)->get(route('warehouse.index', ['category' => 'all']));
        $active->assertOk();
        $active->assertSee('Активний товар');
        $active->assertDontSee('Архівний товар');

        $archived = $this->actingAs($admin)->get(route('warehouse.index', ['category' => 'all', 'archived' => 1]));
        $archived->assertOk();
        $archived->assertSee('Архівний товар');
        $archived->assertDontSee('Активний товар');
    }

    public function test_archived_name_is_not_counted_as_low_stock(): void
    {
        $admin = $this->makeUser('admin');
        $url = route('warehouse.index', ['category' => 'all']);
        $baseline = $this->actingAs($admin)->get($url)->viewData('lowStockCount');

        $this->makeWarehouseItem('Закінчився', 0, archived: true);

        $response = $this->actingAs($admin)->get($url);

        $response->assertViewHas('lowStockCount', $baseline);
        $response->assertViewHas('archivedCount', 1);
    }

    public function test_search_api_skips_archived_names(): void
    {
        $this->makeWarehouseItem('Папір А4');
        $this->makeWarehouseItem('Папір А3', 5, archived: true);

        $response = $this->actingAs($this->makeUser('admin'))
            ->getJson(route('api.warehouse-items.search', ['q' => 'Папір']));

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonFragment(['name' => 'Папір А4']);
    }

    public function test_issue_by_name_is_refused_for_archived_name(): void
    {
        $item = $this->makeWarehouseItem('Папір А4', 5, archived: true);

        $response = $this->actingAs($this->makeUser('warehouse_keeper'))
            ->from(route('warehouse.index'))
            ->post(route('warehouse.issue-by-name'), ['equipment_type' => 'Папір А4', 'quantity' => 1]);

        $response->assertSessionHas('error');
        $this->assertSame(5, $item->fresh()->quantity);
        $this->assertDatabaseCount('warehouse_movements', 0);
    }

    public function test_receipt_by_name_is_refused_for_archived_name(): void
    {
        $item = $this->makeWarehouseItem('Папір А4', 5, archived: true);

        $response = $this->actingAs($this->makeUser('warehouse_keeper'))
            ->from(route('warehouse.index'))
            ->post(route('warehouse.receipt-by-name'), ['equipment_type' => 'Папір А4', 'quantity' => 2]);

        $response->assertSessionHas('error');
        $this->assertSame(5, $item->fresh()->quantity);
    }

    public function test_single_item_issue_and_receipt_are_refused_when_archived(): void
    {
        $keeper = $this->makeUser('warehouse_keeper');
        $item = $this->makeWarehouseItem('Папір А4', 5, archived: true);

        $this->actingAs($keeper)->post(route('warehouse.issue', $item), ['quantity' => 1])->assertSessionHas('error');
        $this->actingAs($keeper)->post(route('warehouse.receipt', $item), ['quantity' => 1])->assertSessionHas('error');

        $this->assertSame(5, $item->fresh()->quantity);
    }

    public function test_batch_issue_service_refuses_archived_item(): void
    {
        $item = $this->makeWarehouseItem('Папір А4', 5, archived: true);

        $this->expectException(\RuntimeException::class);

        app(WarehouseIssueService::class)->issueBatch(
            [['inventory_id' => $item->id, 'quantity' => 1]],
            ['note' => null],
            null,
            $this->makeUser('admin')
        );
    }

    /**
     * The SQLite test schema still points purchase_request_items.warehouse_item_id at the legacy
     * warehouse_items table, so a legacy row with the same id is created to satisfy that key.
     */
    public function test_receiving_a_purchase_request_restores_the_archived_name(): void
    {
        $admin = $this->makeUser('admin');
        $first = $this->makeWarehouseItem('Папір А4', 1, archived: true);
        $second = $this->makeWarehouseItem('Папір А4', 0, archived: true);

        WarehouseItem::forceCreate(['id' => $first->id, 'name' => 'Папір А4', 'code' => 'LEGACY-FK']);

        $purchaseRequest = PurchaseRequest::factory()->approved()->create(['user_id' => $admin->id]);
        $requestItem = PurchaseRequestItem::factory()->create([
            'purchase_request_id' => $purchaseRequest->id,
            'item_name' => 'Папір А4',
            'warehouse_item_id' => $first->id,
        ]);

        $response = $this->actingAs($admin)->postJson(route('purchase-requests.receive', $purchaseRequest), [
            'items' => [[
                'purchase_request_item_id' => $requestItem->id,
                'actual_quantity' => 4,
                'action' => 'update_existing',
            ]],
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertNull($first->fresh()->archived_at);
        $this->assertNull($second->fresh()->archived_at);
        $this->assertSame(5, $first->fresh()->quantity);
    }

    public function test_show_by_name_marks_archived_name(): void
    {
        $this->makeWarehouseItem('Папір А4', 5, archived: true);

        $response = $this->actingAs($this->makeUser('admin'))
            ->get(route('warehouse.show-by-name', ['name' => 'Папір А4']));

        $response->assertOk();
        $response->assertSee('В архіві');
        $response->assertSee('Відновити з архіву');
    }
}
