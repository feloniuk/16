<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\RoomInventory;
use App\Models\User;
use App\Models\WarehouseInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WarehouseInventoryPagesTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    /**
     * @return array<string, array{0: string}>
     */
    public static function warehouseRoles(): array
    {
        return [
            'admin' => ['admin'],
            'warehouse_keeper' => ['warehouse_keeper'],
        ];
    }

    private function makeUser(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function makeWarehouseItem(string $equipmentType = 'Папір А4', int $quantity = 10): RoomInventory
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

    private function makeInventory(User $user, string $status = 'in_progress'): WarehouseInventory
    {
        return WarehouseInventory::create([
            'user_id' => $user->id,
            'inventory_date' => today()->toDateString(),
            'status' => $status,
            'notes' => 'Планова перевірка',
        ]);
    }

    #[DataProvider('warehouseRoles')]
    public function test_create_page_renders_with_items(string $role): void
    {
        $item = $this->makeWarehouseItem('Папір А4');

        $response = $this->actingAs($this->makeUser($role))->get(route('warehouse-inventory.create'));

        $response->assertOk();
        $response->assertViewIs('warehouse-inventory.create');
        $response->assertSee('Нова інвентаризація');
        $response->assertSee('Папір А4');
        $response->assertSee('name="items[]" value="'.$item->id.'"', false);
        $response->assertSee(route('warehouse-inventory.store'), false);
    }

    public function test_create_page_renders_without_any_items(): void
    {
        RoomInventory::query()->delete();

        $response = $this->actingAs($this->makeUser('admin'))->get(route('warehouse-inventory.create'));

        $response->assertOk();
        $response->assertSee('Немає позицій для інвентаризації');
    }

    public function test_create_page_renders_item_whose_branch_is_missing(): void
    {
        $orphan = RoomInventory::create([
            'admin_telegram_id' => 0,
            'branch_id' => 987654,
            'room_number' => '5',
            'equipment_type' => 'Сканер без філії',
            'quantity' => 1,
        ]);

        $response = $this->actingAs($this->makeUser('admin'))->get(route('warehouse-inventory.create'));

        $response->assertOk();
        $response->assertSee('Сканер без філії');
        $response->assertSee('Без філії');
        $response->assertSee('name="items[]" value="'.$orphan->id.'"', false);
    }

    public function test_create_page_form_fields_match_store_validation(): void
    {
        $this->makeWarehouseItem();

        $response = $this->actingAs($this->makeUser('admin'))->get(route('warehouse-inventory.create'));

        $response->assertSee('name="inventory_date"', false);
        $response->assertSee('name="notes"', false);
        $response->assertDontSee('name="branch_id"', false);
    }

    public function test_store_rejects_empty_selection(): void
    {
        $response = $this->actingAs($this->makeUser('admin'))
            ->from(route('warehouse-inventory.create'))
            ->post(route('warehouse-inventory.store'), [
                'inventory_date' => today()->toDateString(),
            ]);

        $response->assertRedirect(route('warehouse-inventory.create'));
        $response->assertSessionHasErrors('items');
        $this->assertSame(0, WarehouseInventory::count());
    }

    #[DataProvider('warehouseRoles')]
    public function test_index_page_renders(string $role): void
    {
        $user = $this->makeUser($role);
        $inventory = $this->makeInventory($user);

        $response = $this->actingAs($user)->get(route('warehouse-inventory.index'));

        $response->assertOk();
        $response->assertSee($inventory->inventory_number);
    }

    #[DataProvider('warehouseRoles')]
    public function test_quick_page_renders(string $role): void
    {
        $this->makeWarehouseItem('Тонер Canon');

        $response = $this->actingAs($this->makeUser($role))->get(route('warehouse-inventory.quick'));

        $response->assertOk();
        $response->assertSee('Тонер Canon');
    }

    #[DataProvider('warehouseRoles')]
    public function test_show_page_renders(string $role): void
    {
        $user = $this->makeUser($role);
        $inventory = $this->makeInventory($user, 'completed');

        $response = $this->actingAs($user)->get(route('warehouse-inventory.show', $inventory));

        $response->assertOk();
        $response->assertSee($inventory->inventory_number);
    }

    #[DataProvider('warehouseRoles')]
    public function test_edit_page_renders_for_inventory_in_progress(string $role): void
    {
        $user = $this->makeUser($role);
        $inventory = $this->makeInventory($user);

        $response = $this->actingAs($user)->get(route('warehouse-inventory.edit', $inventory));

        $response->assertOk();
        $response->assertSee($inventory->inventory_number);
    }

    public function test_edit_page_redirects_for_completed_inventory(): void
    {
        $user = $this->makeUser('admin');
        $inventory = $this->makeInventory($user, 'completed');

        $response = $this->actingAs($user)
            ->from(route('warehouse-inventory.index'))
            ->get(route('warehouse-inventory.edit', $inventory));

        $response->assertRedirect(route('warehouse-inventory.index'));
        $response->assertSessionHasErrors();
    }

    public function test_director_cannot_open_warehouse_inventory_pages(): void
    {
        $director = $this->makeUser('director');

        $this->actingAs($director)->get(route('warehouse-inventory.create'))->assertForbidden();
        $this->actingAs($director)->get(route('warehouse-inventory.index'))->assertForbidden();
    }

    public function test_missing_inventory_returns_not_found(): void
    {
        $this->actingAs($this->makeUser('admin'))
            ->get('/warehouse-inventory/999999')
            ->assertNotFound();
    }
}
