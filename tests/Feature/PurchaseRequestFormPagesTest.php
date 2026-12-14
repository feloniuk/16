<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\PurchaseRequest;
use App\Models\RoomInventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * The create and edit pages of purchase requests group warehouse stock by name with portable SQL
 * (they used GROUP_CONCAT(... ORDER BY ... LIMIT 1), which only MariaDB accepts).
 */
class PurchaseRequestFormPagesTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    private Branch $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Branch::factory()->create(['name' => 'Поліклініка']);
        Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID, 'name' => 'Склад']);
        RoomInventory::query()->delete();
    }

    private function makeUser(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeStock(array $attributes): RoomInventory
    {
        return RoomInventory::create(array_merge([
            'admin_telegram_id' => 0,
            'branch_id' => self::WAREHOUSE_BRANCH_ID,
            'room_number' => 'Склад',
            'equipment_type' => 'Папір А4',
            'inventory_number' => 'INV-'.uniqid(),
            'quantity' => 1,
            'min_quantity' => 0,
            'unit' => 'шт',
        ], $attributes));
    }

    public function test_create_page_renders_for_admin_and_warehouse_keeper(): void
    {
        $this->makeStock(['equipment_type' => 'Папір А4', 'quantity' => 5]);

        foreach (['admin', 'warehouse_keeper'] as $role) {
            $response = $this->actingAs($this->makeUser($role))->get(route('purchase-requests.create'))->assertOk();

            $this->assertSame(['Папір А4'], $response->viewData('warehouseItems')->pluck('equipment_type')->all());
        }
    }

    public function test_create_page_renders_with_an_empty_warehouse(): void
    {
        $response = $this->actingAs($this->makeUser())->get(route('purchase-requests.create'))->assertOk();

        $this->assertCount(0, $response->viewData('warehouseItems'));
        $this->assertCount(0, $response->viewData('lowStockItems'));
    }

    public function test_create_page_groups_stock_by_name_and_takes_the_newest_full_name(): void
    {
        $this->makeStock(['equipment_type' => 'Картридж', 'full_name' => 'Картридж старий', 'quantity' => 2, 'min_quantity' => 3, 'price' => 100]);
        $this->makeStock(['equipment_type' => 'Картридж', 'full_name' => 'Картридж HP 85A', 'quantity' => 4, 'min_quantity' => 5, 'price' => 150]);
        $this->makeStock(['equipment_type' => 'Миша', 'full_name' => null, 'quantity' => 3]);
        $this->makeStock(['equipment_type' => 'Монітор', 'branch_id' => $this->clinic->id, 'quantity' => 1]);
        $this->makeStock(['equipment_type' => 'Клавіатура', 'quantity' => 9, 'archived_at' => now()]);

        $response = $this->actingAs($this->makeUser())->get(route('purchase-requests.create'))->assertOk();

        /** @var Collection<int, RoomInventory> $items */
        $items = $response->viewData('warehouseItems')->keyBy('equipment_type');

        $this->assertSame(['Картридж', 'Миша'], $items->keys()->all());
        $this->assertSame('Картридж HP 85A', $items['Картридж']->full_name);
        $this->assertEquals(6, $items['Картридж']->total_quantity);
        $this->assertSame(5, $items['Картридж']->min_quantity);
        $this->assertEquals(150, $items['Картридж']->price);
        $this->assertSame('', $items['Миша']->full_name);
    }

    public function test_create_page_lists_only_names_at_or_below_their_minimum_as_low_stock(): void
    {
        $this->makeStock(['equipment_type' => 'Тонер', 'quantity' => 2, 'min_quantity' => 5]);
        $this->makeStock(['equipment_type' => 'Ручки', 'quantity' => 5, 'min_quantity' => 5]);
        $this->makeStock(['equipment_type' => 'Скоби', 'quantity' => 10, 'min_quantity' => 5]);
        $this->makeStock(['equipment_type' => 'Тонер', 'quantity' => 1, 'min_quantity' => 0, 'archived_at' => now()]);

        $response = $this->actingAs($this->makeUser())->get(route('purchase-requests.create'))->assertOk();

        $this->assertSame(['Ручки', 'Тонер'], $response->viewData('lowStockItems')->pluck('equipment_type')->all());
        $response->assertSee('Недостає: 3');
    }

    public function test_edit_page_renders_with_grouped_stock(): void
    {
        $admin = $this->makeUser();
        $this->makeStock(['equipment_type' => 'Папір А4', 'full_name' => 'Папір Svetocopy', 'quantity' => 7]);
        $purchaseRequest = PurchaseRequest::factory()->create(['user_id' => $admin->id]);

        $response = $this->actingAs($admin)->get(route('purchase-requests.edit', $purchaseRequest))->assertOk();

        $items = $response->viewData('warehouseItems');
        $this->assertCount(1, $items);
        $this->assertSame('Папір Svetocopy', $items->first()->full_name);
        $this->assertEquals(7, $items->first()->total_quantity);
    }

    public function test_edit_page_renders_with_an_empty_warehouse_for_warehouse_keeper(): void
    {
        $purchaseRequest = PurchaseRequest::factory()->create(['user_id' => $this->makeUser()->id]);

        $this->actingAs($this->makeUser('warehouse_keeper'))
            ->get(route('purchase-requests.edit', $purchaseRequest))
            ->assertOk();
    }

    public function test_form_pages_are_closed_for_director(): void
    {
        $purchaseRequest = PurchaseRequest::factory()->create(['user_id' => $this->makeUser()->id]);
        $director = $this->makeUser('director');

        $this->actingAs($director)->get(route('purchase-requests.create'))->assertForbidden();
        $this->actingAs($director)->get(route('purchase-requests.edit', $purchaseRequest))->assertForbidden();
    }
}
