<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\RoomInventory;
use App\Models\User;
use App\Models\WarehouseInventory;
use App\Models\WarehouseInventoryItem;
use App\Models\WarehouseMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseInventoryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    private function makeUser(string $role = 'warehouse_keeper'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function makeStock(string $equipmentType, int $quantity): RoomInventory
    {
        if (! Branch::find(self::WAREHOUSE_BRANCH_ID)) {
            Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID, 'name' => 'Склад']);
        }

        return RoomInventory::create([
            'admin_telegram_id' => 0,
            'branch_id' => self::WAREHOUSE_BRANCH_ID,
            'room_number' => 'Склад',
            'equipment_type' => $equipmentType,
            'quantity' => $quantity,
            'unit' => 'шт',
        ]);
    }

    /**
     * @param  array<int, RoomInventory>  $stock
     */
    private function storeInventory(User $user, array $stock): WarehouseInventory
    {
        $this->actingAs($user)->post(route('warehouse-inventory.store'), [
            'inventory_date' => '2026-12-01',
            'notes' => 'Планова перевірка',
            'items' => array_map(fn (RoomInventory $item): int => $item->id, $stock),
        ])->assertRedirect(route('warehouse-inventory.index'))->assertSessionHas('success');

        return WarehouseInventory::query()->latest('id')->firstOrFail();
    }

    private function itemFor(WarehouseInventory $inventory, RoomInventory $stock): WarehouseInventoryItem
    {
        return WarehouseInventoryItem::where('warehouse_inventory_id', $inventory->id)
            ->where('inventory_id', $stock->id)
            ->firstOrFail();
    }

    public function test_store_creates_inventory_with_a_snapshot_of_the_selected_items(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $this->makeStock('Не обрано', 7);

        $inventory = $this->storeInventory($user, [$paper, $toner]);

        $this->assertSame('in_progress', $inventory->status);
        $this->assertSame($user->id, $inventory->user_id);
        $this->assertSame('2026-12-01', $inventory->inventory_date->toDateString());
        $this->assertCount(2, $inventory->items);
        $this->assertEqualsCanonicalizing([$paper->id, $toner->id], $inventory->items->pluck('inventory_id')->all());

        $item = $this->itemFor($inventory, $paper);
        $this->assertSame(10, $item->system_quantity);
        $this->assertSame(10, $item->actual_quantity);
        $this->assertSame(0, $item->difference);
        $this->assertTrue($item->warehouseInventory->is($inventory));
        $this->assertTrue($item->inventoryItem->is($paper));
        $this->assertSame(0, WarehouseMovement::count());
    }

    public function test_store_rejects_unknown_item_and_creates_nothing(): void
    {
        $response = $this->actingAs($this->makeUser())
            ->from(route('warehouse-inventory.create'))
            ->post(route('warehouse-inventory.store'), [
                'inventory_date' => '2026-12-01',
                'items' => [999999],
            ]);

        $response->assertRedirect(route('warehouse-inventory.create'));
        $response->assertSessionHasErrors('items.0');
        $this->assertSame(0, WarehouseInventory::count());
        $this->assertSame(0, WarehouseInventoryItem::count());
    }

    public function test_show_and_edit_pages_list_the_items_of_the_inventory(): void
    {
        $user = $this->makeUser('admin');
        $inventory = $this->storeInventory($user, [$this->makeStock('Папір А4', 10), $this->makeStock('Тонер Canon', 3)]);

        foreach (['warehouse-inventory.show', 'warehouse-inventory.edit'] as $routeName) {
            $response = $this->actingAs($user)->get(route($routeName, $inventory));

            $response->assertOk();
            $response->assertSee('Папір А4');
            $response->assertSee('Тонер Canon');
            $this->assertCount(2, $response->viewData('inventory')->items);
        }
    }

    public function test_index_counts_only_the_items_of_each_inventory(): void
    {
        $user = $this->makeUser();
        $first = $this->storeInventory($user, [$this->makeStock('Папір А4', 10)]);
        $second = $this->storeInventory($user, [$this->makeStock('Тонер Canon', 3), $this->makeStock('Ручки', 50)]);

        $inventories = $this->actingAs($user)->get(route('warehouse-inventory.index'))
            ->assertOk()
            ->viewData('inventories');

        $this->assertSame(1, $inventories->firstWhere('id', $first->id)->items_count);
        $this->assertSame(2, $inventories->firstWhere('id', $second->id)->items_count);
    }

    public function test_items_of_another_inventory_never_leak(): void
    {
        $user = $this->makeUser('admin');
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);

        $first = WarehouseInventory::forceCreate([
            'id' => $paper->id,
            'user_id' => $user->id,
            'inventory_date' => '2026-12-01',
            'status' => 'in_progress',
        ]);
        WarehouseInventoryItem::create([
            'warehouse_inventory_id' => $first->id,
            'inventory_id' => $toner->id,
            'system_quantity' => 3,
            'actual_quantity' => 3,
            'difference' => 0,
        ]);
        $second = $this->storeInventory($user, [$paper]);

        $this->assertSame($first->id, $paper->id);
        $this->assertNotSame($first->id, $second->id);

        $this->assertSame([$toner->id], $first->items()->pluck('inventory_id')->all());
        $this->assertSame([$paper->id], $second->items()->pluck('inventory_id')->all());

        $response = $this->actingAs($user)->get(route('warehouse-inventory.show', $first));
        $response->assertOk();
        $response->assertSee('Тонер Canon');
        $response->assertDontSee('Папір А4');
    }

    public function test_update_item_stores_the_actual_quantity_and_difference(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $item = $this->itemFor($inventory, $paper);

        $response = $this->actingAs($user)->patchJson(
            route('warehouse-inventory.update-item', [$inventory, $item]),
            ['actual_quantity' => 7, 'note' => 'Пошкоджено 3 пачки']
        );

        $response->assertOk()->assertJson(['success' => true, 'difference' => -3]);

        $item->refresh();
        $this->assertSame(7, $item->actual_quantity);
        $this->assertSame(-3, $item->difference);
        $this->assertSame('Пошкоджено 3 пачки', $item->note);
        $this->assertSame(-3, $inventory->fresh()->items->first()->difference);
        $this->assertSame(1, $inventory->fresh()->total_discrepancies);
        $this->assertEquals(10, $paper->fresh()->quantity);
    }

    public function test_update_item_rejects_invalid_quantity(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $item = $this->itemFor($inventory, $paper);

        $this->actingAs($user)
            ->patchJson(route('warehouse-inventory.update-item', [$inventory, $item]), ['actual_quantity' => -1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('actual_quantity');

        $this->assertSame(10, $item->fresh()->actual_quantity);
    }

    public function test_update_item_does_not_accept_an_item_of_another_inventory(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $first = $this->storeInventory($user, [$paper]);
        $second = $this->storeInventory($user, [$toner]);
        $foreignItem = $this->itemFor($second, $toner);

        $this->actingAs($user)
            ->patchJson(route('warehouse-inventory.update-item', [$first, $foreignItem]), ['actual_quantity' => 1])
            ->assertNotFound();

        $this->assertSame(3, $foreignItem->fresh()->actual_quantity);
    }

    public function test_update_item_is_refused_for_a_completed_inventory(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $item = $this->itemFor($inventory, $paper);
        $inventory->update(['status' => 'completed']);

        $this->actingAs($user)
            ->patchJson(route('warehouse-inventory.update-item', [$inventory, $item]), ['actual_quantity' => 1])
            ->assertUnprocessable();

        $this->assertSame(10, $item->fresh()->actual_quantity);
    }

    public function test_complete_adjusts_stock_and_writes_movements_for_discrepancies_only(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $pens = $this->makeStock('Ручки', 50);
        $inventory = $this->storeInventory($user, [$paper, $toner, $pens]);

        $this->actingAs($user)->patchJson(
            route('warehouse-inventory.update-item', [$inventory, $this->itemFor($inventory, $paper)]),
            ['actual_quantity' => 7, 'note' => 'Пошкоджено']
        )->assertOk();
        $this->actingAs($user)->patchJson(
            route('warehouse-inventory.update-item', [$inventory, $this->itemFor($inventory, $toner)]),
            ['actual_quantity' => 5]
        )->assertOk();

        $response = $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory));

        $response->assertRedirect(route('warehouse-inventory.show', $inventory));
        $response->assertSessionHas('success');
        $this->assertSame('completed', $inventory->fresh()->status);
        $this->assertEquals(7, $paper->fresh()->quantity);
        $this->assertEquals(5, $toner->fresh()->quantity);
        $this->assertEquals(50, $pens->fresh()->quantity);

        $this->assertSame(2, WarehouseMovement::count());
        $this->assertSame(0, WarehouseMovement::where('inventory_id', $pens->id)->count());

        $paperMovement = WarehouseMovement::where('inventory_id', $paper->id)->firstOrFail();
        $this->assertSame('inventory', $paperMovement->type);
        $this->assertEquals(-3, $paperMovement->quantity);
        $this->assertEquals(7, $paperMovement->balance_after);
        $this->assertSame($user->id, $paperMovement->user_id);
        $this->assertSame('2026-12-01', $paperMovement->operation_date->toDateString());
        $this->assertStringContainsString($inventory->inventory_number, $paperMovement->note);
        $this->assertStringContainsString('Пошкоджено', $paperMovement->note);

        $tonerMovement = WarehouseMovement::where('inventory_id', $toner->id)->firstOrFail();
        $this->assertEquals(2, $tonerMovement->quantity);
        $this->assertEquals(5, $tonerMovement->balance_after);
    }

    public function test_complete_does_not_touch_stock_counted_in_another_inventory(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $first = $this->storeInventory($user, [$toner]);
        $second = $this->storeInventory($user, [$paper]);

        $this->actingAs($user)->patchJson(
            route('warehouse-inventory.update-item', [$second, $this->itemFor($second, $paper)]),
            ['actual_quantity' => 1]
        )->assertOk();

        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $first))
            ->assertRedirect(route('warehouse-inventory.show', $first));

        $this->assertSame('completed', $first->fresh()->status);
        $this->assertSame('in_progress', $second->fresh()->status);
        $this->assertEquals(10, $paper->fresh()->quantity);
        $this->assertEquals(3, $toner->fresh()->quantity);
        $this->assertSame(0, WarehouseMovement::count());
    }

    public function test_completing_twice_does_not_adjust_stock_again(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $this->actingAs($user)->patchJson(
            route('warehouse-inventory.update-item', [$inventory, $this->itemFor($inventory, $paper)]),
            ['actual_quantity' => 7]
        )->assertOk();
        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory));
        $paper->update(['quantity' => 20]);

        $response = $this->actingAs($user)
            ->from(route('warehouse-inventory.show', $inventory))
            ->patch(route('warehouse-inventory.complete', $inventory));

        $response->assertRedirect(route('warehouse-inventory.show', $inventory));
        $response->assertSessionHasErrors();
        $this->assertEquals(20, $paper->fresh()->quantity);
        $this->assertSame(1, WarehouseMovement::count());
    }

    public function test_quick_inventory_creates_completed_inventory_with_items_and_movements(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);

        $response = $this->actingAs($user)->post(route('warehouse-inventory.process-quick'), [
            'notes' => 'Швидка перевірка',
            'items' => [
                ['id' => $paper->id, 'actual_quantity' => 8, 'note' => 'Нестача'],
                ['id' => $toner->id, 'actual_quantity' => 3, 'note' => ''],
            ],
        ]);

        $response->assertRedirect(route('warehouse-inventory.index'));
        $response->assertSessionHas('success');

        $inventory = WarehouseInventory::query()->sole();
        $this->assertSame('completed', $inventory->status);
        $this->assertCount(2, $inventory->items);
        $this->assertSame(-2, $this->itemFor($inventory, $paper)->difference);
        $this->assertSame(10, $this->itemFor($inventory, $paper)->system_quantity);
        $this->assertSame(0, $this->itemFor($inventory, $toner)->difference);

        $this->assertEquals(8, $paper->fresh()->quantity);
        $this->assertEquals(3, $toner->fresh()->quantity);

        $movement = WarehouseMovement::query()->sole();
        $this->assertSame($paper->id, $movement->inventory_id);
        $this->assertEquals(-2, $movement->quantity);
        $this->assertEquals(8, $movement->balance_after);
        $this->assertStringContainsString('Нестача', $movement->note);

        $this->actingAs($user)->get(route('warehouse-inventory.show', $inventory))
            ->assertOk()
            ->assertSee('Папір А4')
            ->assertSee('Тонер Canon');
    }

    public function test_quick_inventory_rejects_negative_quantity_and_changes_nothing(): void
    {
        $paper = $this->makeStock('Папір А4', 10);

        $response = $this->actingAs($this->makeUser())
            ->from(route('warehouse-inventory.quick'))
            ->post(route('warehouse-inventory.process-quick'), [
                'items' => [['id' => $paper->id, 'actual_quantity' => -1, 'note' => '']],
            ]);

        $response->assertRedirect(route('warehouse-inventory.quick'));
        $response->assertSessionHasErrors('items.0.actual_quantity');
        $this->assertSame(0, WarehouseInventory::count());
        $this->assertEquals(10, $paper->fresh()->quantity);
    }

    public function test_deleting_an_inventory_removes_only_its_own_items(): void
    {
        $user = $this->makeUser();
        $first = $this->storeInventory($user, [$this->makeStock('Папір А4', 10)]);
        $second = $this->storeInventory($user, [$this->makeStock('Тонер Canon', 3)]);

        $first->delete();

        $this->assertSame(0, WarehouseInventoryItem::where('warehouse_inventory_id', $first->id)->count());
        $this->assertSame(1, $second->items()->count());
    }

    public function test_director_cannot_create_or_complete_inventories(): void
    {
        $keeper = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($keeper, [$paper]);
        $director = $this->makeUser('director');

        $this->actingAs($director)
            ->post(route('warehouse-inventory.store'), ['inventory_date' => '2026-12-01', 'items' => [$paper->id]])
            ->assertForbidden();
        $this->actingAs($director)->patch(route('warehouse-inventory.complete', $inventory))->assertForbidden();

        $this->assertSame(1, WarehouseInventory::count());
        $this->assertSame('in_progress', $inventory->fresh()->status);
    }
}
