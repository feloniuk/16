<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\RoomInventory;
use App\Models\User;
use App\Models\WarehouseMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseItemValidationRedirectTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    private function makeUser(string $role = 'warehouse_keeper'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeItem(array $attributes = []): RoomInventory
    {
        $branchId = $attributes['branch_id'] ?? self::WAREHOUSE_BRANCH_ID;

        if (! Branch::find($branchId)) {
            Branch::factory()->create(['id' => $branchId]);
        }

        return RoomInventory::create(array_merge([
            'admin_telegram_id' => 0,
            'branch_id' => self::WAREHOUSE_BRANCH_ID,
            'room_number' => 'Склад',
            'equipment_type' => 'Ручки',
            'inventory_number' => 'WH-1',
            'quantity' => 10,
            'min_quantity' => 1,
            'unit' => 'шт',
        ], $attributes));
    }

    /**
     * @return array<string, mixed>
     */
    private function validItemPayload(): array
    {
        return [
            'equipment_type' => 'Папір А4',
            'inventory_number' => 'WH-NEW',
            'unit' => 'пач',
            'quantity' => 5,
            'min_quantity' => 2,
            'price' => '120.50',
            'category' => 'канцелярські товари',
        ];
    }

    public function test_store_validation_failure_without_referer_returns_to_the_create_form(): void
    {
        $response = $this->actingAs($this->makeUser())->post(route('warehouse.store'), ['equipment_type' => 'Папір']);

        $response->assertRedirect(route('warehouse.create'));
        $response->assertSessionHasErrors([
            'inventory_number' => 'Вкажіть код товару',
            'unit' => 'Вкажіть одиницю виміру',
            'quantity' => 'Вкажіть кількість',
            'min_quantity',
        ]);
        $this->assertDatabaseMissing('room_inventory', ['equipment_type' => 'Папір']);
    }

    public function test_store_validation_failure_returns_to_the_referer(): void
    {
        $response = $this->actingAs($this->makeUser())
            ->from(route('warehouse.index'))
            ->post(route('warehouse.store'), []);

        $response->assertRedirect(route('warehouse.index'));
        $response->assertSessionHasErrors('equipment_type');
    }

    public function test_store_rejects_duplicate_code_unknown_category_and_negative_numbers(): void
    {
        $this->makeItem(['inventory_number' => 'WH-NEW']);

        $response = $this->actingAs($this->makeUser())->post(route('warehouse.store'), array_merge($this->validItemPayload(), [
            'category' => 'неіснуюча',
            'quantity' => -1,
            'price' => -5,
        ]));

        $response->assertRedirect(route('warehouse.create'));
        $response->assertSessionHasErrors([
            'inventory_number' => 'Товар з таким кодом вже існує',
            'category' => 'Оберіть категорію зі списку',
            'quantity',
            'price',
        ]);
        $this->assertSame(1, RoomInventory::where('inventory_number', 'WH-NEW')->count());
    }

    public function test_store_creates_item_with_initial_receipt_movement(): void
    {
        Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID]);
        $user = $this->makeUser('admin');

        $response = $this->actingAs($user)->post(route('warehouse.store'), $this->validItemPayload());

        $response->assertRedirect(route('warehouse.index'));
        $response->assertSessionHas('success');

        $item = RoomInventory::where('inventory_number', 'WH-NEW')->firstOrFail();
        $this->assertSame(self::WAREHOUSE_BRANCH_ID, (int) $item->branch_id);
        $this->assertSame('канцелярські товари', $item->room_number);
        $this->assertSame(5, $item->quantity);
        $this->assertDatabaseHas('warehouse_movements', [
            'inventory_id' => $item->id,
            'type' => 'receipt',
            'quantity' => 5,
            'balance_after' => 5,
            'user_id' => $user->id,
        ]);
    }

    public function test_store_with_zero_quantity_creates_no_movement(): void
    {
        Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID]);

        $this->actingAs($this->makeUser())
            ->post(route('warehouse.store'), array_merge($this->validItemPayload(), ['quantity' => 0, 'category' => null]))
            ->assertRedirect(route('warehouse.index'));

        $this->assertSame('Загальний', RoomInventory::where('inventory_number', 'WH-NEW')->firstOrFail()->room_number);
        $this->assertSame(0, WarehouseMovement::count());
    }

    public function test_update_validation_failure_without_referer_returns_to_the_edit_form(): void
    {
        $item = $this->makeItem();

        $response = $this->actingAs($this->makeUser())->patch(route('warehouse.update', $item), ['equipment_type' => '']);

        $response->assertRedirect(route('warehouse.edit', $item));
        $response->assertSessionHasErrors(['equipment_type' => 'Вкажіть найменування товару', 'inventory_number', 'unit', 'min_quantity']);
        $this->assertSame('Ручки', $item->fresh()->equipment_type);
    }

    public function test_update_keeps_own_code_but_rejects_a_code_of_another_item(): void
    {
        $item = $this->makeItem();
        $this->makeItem(['inventory_number' => 'WH-2', 'equipment_type' => 'Олівці']);
        $user = $this->makeUser();
        $payload = ['equipment_type' => 'Ручки сині', 'inventory_number' => 'WH-2', 'unit' => 'шт', 'min_quantity' => 3];

        $this->actingAs($user)->patch(route('warehouse.update', $item), $payload)
            ->assertRedirect(route('warehouse.edit', $item))
            ->assertSessionHasErrors(['inventory_number' => 'Товар з таким кодом вже існує']);

        $this->actingAs($user)->patch(route('warehouse.update', $item), array_merge($payload, ['inventory_number' => 'WH-1']))
            ->assertRedirect(route('warehouse.show', $item))
            ->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame('Ручки сині', $item->equipment_type);
        $this->assertSame(3, $item->min_quantity);
        $this->assertSame(10, $item->quantity);
        $this->assertSame('Загальний', $item->room_number);
    }

    public function test_receipt_and_issue_validation_failure_without_referer_returns_to_the_item_page(): void
    {
        $item = $this->makeItem();
        $user = $this->makeUser();

        $this->actingAs($user)->post(route('warehouse.receipt', $item), ['quantity' => 0])
            ->assertRedirect(route('warehouse.show', $item))
            ->assertSessionHasErrors(['quantity' => 'Кількість має бути не менше 1']);

        $this->actingAs($user)->post(route('warehouse.issue', $item), [])
            ->assertRedirect(route('warehouse.show', $item))
            ->assertSessionHasErrors(['quantity' => 'Вкажіть кількість']);

        $this->assertSame(10, $item->fresh()->quantity);
        $this->assertSame(0, WarehouseMovement::count());
    }

    public function test_issue_validation_failure_returns_to_the_referer(): void
    {
        $item = $this->makeItem();
        $referer = route('warehouse.show-by-name', ['name' => 'Ручки']);

        $this->actingAs($this->makeUser())->from($referer)
            ->post(route('warehouse.issue', $item), ['quantity' => 'багато'])
            ->assertRedirect($referer)
            ->assertSessionHasErrors('quantity');
    }

    public function test_receipt_and_issue_still_move_stock(): void
    {
        $item = $this->makeItem();
        $user = $this->makeUser();

        $this->actingAs($user)->post(route('warehouse.receipt', $item), ['quantity' => 5, 'document_number' => 'ПН-7'])
            ->assertRedirect(route('warehouse.show', $item))
            ->assertSessionHas('success');
        $this->assertSame(15, $item->fresh()->quantity);

        $this->actingAs($user)->post(route('warehouse.issue', $item), ['quantity' => 4, 'issued_to' => 'Реєстратура'])
            ->assertRedirect(route('warehouse.show', $item))
            ->assertSessionHas('success');
        $this->assertSame(11, $item->fresh()->quantity);

        $this->assertDatabaseHas('warehouse_movements', ['inventory_id' => $item->id, 'type' => 'receipt', 'quantity' => 5, 'balance_after' => 15, 'document_number' => 'ПН-7']);
        $this->assertDatabaseHas('warehouse_movements', ['inventory_id' => $item->id, 'type' => 'issue', 'quantity' => -4, 'balance_after' => 11]);
    }

    public function test_issue_more_than_in_stock_returns_an_error_and_keeps_the_balance(): void
    {
        $item = $this->makeItem();

        $this->actingAs($this->makeUser())->post(route('warehouse.issue', $item), ['quantity' => 11])
            ->assertRedirect(route('warehouse.show', $item))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(10, $item->fresh()->quantity);
        $this->assertSame(0, WarehouseMovement::count());
    }

    public function test_item_actions_on_a_non_warehouse_record_are_not_found_even_with_invalid_input(): void
    {
        $equipment = $this->makeItem(['branch_id' => 2, 'inventory_number' => 'EQ-1']);
        $user = $this->makeUser();

        $this->actingAs($user)->patch(route('warehouse.update', $equipment), [])->assertNotFound();
        $this->actingAs($user)->post(route('warehouse.receipt', $equipment), [])->assertNotFound();
        $this->actingAs($user)->post(route('warehouse.issue', $equipment), ['quantity' => 1])->assertNotFound();

        $this->assertSame(10, $equipment->fresh()->quantity);
    }

    public function test_other_roles_cannot_use_item_actions(): void
    {
        $item = $this->makeItem();
        $director = $this->makeUser('director');

        $this->actingAs($director)->post(route('warehouse.store'), $this->validItemPayload())->assertForbidden();
        $this->actingAs($director)->patch(route('warehouse.update', $item), [])->assertForbidden();
        $this->actingAs($director)->post(route('warehouse.receipt', $item), ['quantity' => 1])->assertForbidden();
        $this->actingAs($director)->post(route('warehouse.issue', $item), ['quantity' => 1])->assertForbidden();

        $this->assertSame(10, $item->fresh()->quantity);
    }

    public function test_archive_validation_failure_without_referer_returns_to_the_warehouse_list(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->post(route('warehouse.archive-by-name'), [])
            ->assertRedirect(route('warehouse.index'))
            ->assertSessionHasErrors(['equipment_type' => 'Не вказано найменування']);

        $this->actingAs($user)->post(route('warehouse.restore-by-name'), ['equipment_type' => str_repeat('а', 256)])
            ->assertRedirect(route('warehouse.index'))
            ->assertSessionHasErrors('equipment_type');
    }

    public function test_json_endpoints_answer_validation_failures_with_422(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->postJson(route('warehouse.toggle-priority'), ['equipment_type' => 'Ручки'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('is_priority');

        $this->actingAs($user)->getJson(route('warehouse.room-equipment', ['branch_id' => 999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['branch_id', 'room_number']);
    }
}
