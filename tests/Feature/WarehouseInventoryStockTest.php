<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\RoomInventory;
use App\Models\User;
use App\Models\WarehouseInventory;
use App\Models\WarehouseInventoryItem;
use App\Models\WarehouseMovement;
use App\Services\WarehouseStockTakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Stock-affecting rules of the warehouse stock-take: delta on completion, locking and
 * idempotency, null-safety, numbering, big selections and the archived-name rule.
 */
class WarehouseInventoryStockTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    protected function setUp(): void
    {
        parent::setUp();

        RoomInventory::query()->delete();
    }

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

    private function makeUser(string $role = 'warehouse_keeper'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeStock(string $equipmentType, int $quantity, array $attributes = [], bool $withBranch = true): RoomInventory
    {
        $branchId = $attributes['branch_id'] ?? self::WAREHOUSE_BRANCH_ID;

        if ($withBranch && ! Branch::find($branchId)) {
            Branch::factory()->create(['id' => $branchId, 'name' => $branchId === self::WAREHOUSE_BRANCH_ID ? 'Склад' : 'Філія '.$branchId]);
        }

        return RoomInventory::create(array_merge([
            'admin_telegram_id' => 0,
            'branch_id' => $branchId,
            'room_number' => 'Склад',
            'equipment_type' => $equipmentType,
            'quantity' => $quantity,
            'unit' => 'шт',
        ], $attributes));
    }

    /**
     * @param  array<int, RoomInventory>  $stock
     */
    private function storeInventory(User $user, array $stock): WarehouseInventory
    {
        $this->actingAs($user)->post(route('warehouse-inventory.store'), [
            'inventory_date' => '2026-12-01',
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

    private function enterCount(User $user, WarehouseInventory $inventory, RoomInventory $stock, int $actual, ?string $note = null): void
    {
        $this->actingAs($user)->patchJson(
            route('warehouse-inventory.update-item', [$inventory, $this->itemFor($inventory, $stock)]),
            ['actual_quantity' => $actual, 'note' => $note]
        )->assertOk();
    }

    private function assertNothingApplied(RoomInventory $stock, int $expectedQuantity): void
    {
        $this->assertSame($expectedQuantity, $stock->fresh()->quantity);
        $this->assertSame(0, WarehouseMovement::count());
    }

    public function test_complete_applies_the_discrepancy_on_top_of_an_interim_issue(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $this->enterCount($user, $inventory, $paper, 7, 'Пошкоджено');

        $paper->update(['quantity' => 8]);

        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory))
            ->assertRedirect(route('warehouse-inventory.show', $inventory))
            ->assertSessionHas('success')
            ->assertSessionMissing('warning');

        $this->assertSame(5, $paper->fresh()->quantity);

        $movement = WarehouseMovement::query()->sole();
        $this->assertSame('inventory', $movement->type);
        $this->assertSame($paper->id, $movement->inventory_id);
        $this->assertSame($user->id, $movement->user_id);
        $this->assertSame(-3, $movement->quantity);
        $this->assertSame(5, $movement->balance_after);
        $this->assertSame(8 + $movement->quantity, $movement->balance_after);
        $this->assertStringContainsString($inventory->inventory_number, $movement->note);
        $this->assertStringContainsString('залишок на момент завершення 8', $movement->note);
        $this->assertStringContainsString('Пошкоджено', $movement->note);

        $item = $this->itemFor($inventory, $paper);
        $this->assertSame(10, $item->system_quantity);
        $this->assertSame(7, $item->actual_quantity);
        $this->assertSame(-3, $item->difference);
    }

    public function test_complete_applies_the_discrepancy_on_top_of_an_interim_receipt(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $this->enterCount($user, $inventory, $paper, 12);

        $paper->update(['quantity' => 15]);

        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory))->assertSessionHas('success');

        $this->assertSame(17, $paper->fresh()->quantity);
        $movement = WarehouseMovement::query()->sole();
        $this->assertSame(2, $movement->quantity);
        $this->assertSame(17, $movement->balance_after);
    }

    public function test_complete_never_lets_stock_go_below_zero_and_says_so(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $this->enterCount($user, $inventory, $paper, 4);

        $paper->update(['quantity' => 2]);

        $response = $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory));

        $response->assertSessionHas('success');
        $response->assertSessionHas('warning', fn (string $warning): bool => str_contains($warning, 'Папір А4'));
        $this->assertSame(0, $paper->fresh()->quantity);

        $movement = WarehouseMovement::query()->sole();
        $this->assertSame(-2, $movement->quantity);
        $this->assertSame(0, $movement->balance_after);
        $this->assertStringContainsString('Розбіжність -6 застосовано частково (-2)', $movement->note);

        $this->actingAs($user)->get(route('warehouse-inventory.show', $inventory))->assertOk()->assertSee('Папір А4');
    }

    public function test_complete_writes_no_movement_when_stock_is_already_zero(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $this->enterCount($user, $inventory, $paper, 7);

        $paper->update(['quantity' => 0]);

        $response = $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory));

        $response->assertSessionHas('warning', fn (string $warning): bool => str_contains($warning, 'залишок уже нульовий'));
        $this->assertSame('completed', $inventory->fresh()->status);
        $this->assertNothingApplied($paper, 0);
    }

    public function test_rows_without_discrepancy_keep_interim_changes_and_create_no_movement(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $inventory = $this->storeInventory($user, [$paper, $toner]);
        $this->enterCount($user, $inventory, $toner, 4);

        $paper->update(['quantity' => 6]);

        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory))->assertSessionHas('success');

        $this->assertSame(6, $paper->fresh()->quantity);
        $this->assertSame(4, $toner->fresh()->quantity);
        $this->assertSame(0, WarehouseMovement::where('inventory_id', $paper->id)->count());
        $this->assertSame(1, WarehouseMovement::where('inventory_id', $toner->id)->count());
    }

    public function test_complete_recomputes_a_stale_stored_difference(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $this->itemFor($inventory, $paper)->update(['actual_quantity' => 9, 'difference' => 0]);

        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory))->assertSessionHas('success');

        $this->assertSame(9, $paper->fresh()->quantity);
        $this->assertSame(-1, $this->itemFor($inventory, $paper)->difference);
        $this->assertSame(-1, WarehouseMovement::query()->sole()->quantity);
    }

    public function test_second_completion_is_refused_and_changes_nothing(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $this->enterCount($user, $inventory, $paper, 7);
        $staleCopy = WarehouseInventory::findOrFail($inventory->id);

        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory))->assertSessionHas('success');

        $response = $this->actingAs($user)
            ->from(route('warehouse-inventory.show', $inventory))
            ->patch(route('warehouse-inventory.complete', $inventory));

        $response->assertRedirect(route('warehouse-inventory.show', $inventory));
        $response->assertSessionHasErrors();
        $response->assertSessionMissing('success');
        $this->assertSame(7, $paper->fresh()->quantity);
        $this->assertSame(1, WarehouseMovement::count());

        $this->assertSame('in_progress', $staleCopy->status);

        try {
            app(WarehouseStockTakeService::class)->complete($staleCopy, $user);
            $this->fail('A stale in-progress copy must not complete the stock-take again');
        } catch (\DomainException $exception) {
            $this->assertSame('Інвентаризація вже завершена', $exception->getMessage());
        }

        $this->assertSame(7, $paper->fresh()->quantity);
        $this->assertSame(1, WarehouseMovement::count());
    }

    public function test_counts_cannot_be_changed_after_completion(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $item = $this->itemFor($inventory, $paper);
        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory));

        $this->actingAs($user)
            ->patchJson(route('warehouse-inventory.update-item', [$inventory, $item]), ['actual_quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'Інвентаризація вже завершена');

        $this->actingAs($user)
            ->patchJson(route('warehouse-inventory.update-items', $inventory), ['items' => [['id' => $item->id, 'actual_quantity' => 1]]])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'Інвентаризація вже завершена');

        $this->assertSame(10, $item->fresh()->actual_quantity);
        $this->assertNothingApplied($paper, 10);
    }

    public function test_bulk_save_stores_many_counts_in_one_request(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $inventory = $this->storeInventory($user, [$paper, $toner]);
        $this->itemFor($inventory, $toner)->update(['note' => 'Стара примітка']);

        $response = $this->actingAs($user)->patchJson(route('warehouse-inventory.update-items', $inventory), [
            'items' => [
                ['id' => $this->itemFor($inventory, $paper)->id, 'actual_quantity' => 8, 'note' => 'Нестача'],
                ['id' => $this->itemFor($inventory, $toner)->id, 'actual_quantity' => 5],
            ],
        ]);

        $response->assertOk()->assertJson(['success' => true, 'saved' => 2]);
        $this->assertSame(-2, $this->itemFor($inventory, $paper)->difference);
        $this->assertSame('Нестача', $this->itemFor($inventory, $paper)->note);
        $this->assertSame(2, $this->itemFor($inventory, $toner)->difference);
        $this->assertSame('Стара примітка', $this->itemFor($inventory, $toner)->note);
        $this->assertNothingApplied($paper, 10);
    }

    public function test_bulk_save_rejects_invalid_lines_and_foreign_items(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $inventory = $this->storeInventory($user, [$paper]);
        $other = $this->storeInventory($user, [$toner]);
        $item = $this->itemFor($inventory, $paper);
        $foreign = $this->itemFor($other, $toner);

        $this->actingAs($user)
            ->patchJson(route('warehouse-inventory.update-items', $inventory), ['items' => [['id' => $item->id, 'actual_quantity' => -1]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.actual_quantity' => 'Фактична кількість не може бути від\'ємною']);

        $this->actingAs($user)
            ->patchJson(route('warehouse-inventory.update-items', $inventory), ['items' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $this->actingAs($user)
            ->patchJson(route('warehouse-inventory.update-items', $inventory), ['items' => [
                ['id' => $item->id, 'actual_quantity' => 1],
                ['id' => $foreign->id, 'actual_quantity' => 1],
            ]])
            ->assertUnprocessable()
            ->assertJsonStructure(['error']);

        $this->assertSame(10, $item->fresh()->actual_quantity);
        $this->assertSame(3, $foreign->fresh()->actual_quantity);
    }

    public function test_complete_stores_the_unsaved_counts_sent_with_it(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $item = $this->itemFor($inventory, $paper);

        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory), [
            'selected_count' => 1,
            'items_json' => json_encode([['id' => $item->id, 'actual_quantity' => 6, 'note' => 'Останній підрахунок']]),
        ])->assertRedirect(route('warehouse-inventory.show', $inventory))->assertSessionHas('success');

        $this->assertSame(6, $paper->fresh()->quantity);
        $this->assertSame(6, $item->fresh()->actual_quantity);
        $this->assertSame('Останній підрахунок', $item->fresh()->note);
        $this->assertSame(-4, WarehouseMovement::query()->sole()->quantity);
    }

    public function test_complete_with_a_foreign_or_truncated_count_list_changes_nothing(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $inventory = $this->storeInventory($user, [$paper]);
        $other = $this->storeInventory($user, [$toner]);
        $item = $this->itemFor($inventory, $paper);

        $this->actingAs($user)->from(route('warehouse-inventory.edit', $inventory))
            ->patch(route('warehouse-inventory.complete', $inventory), [
                'items_json' => json_encode([
                    ['id' => $item->id, 'actual_quantity' => 6],
                    ['id' => $this->itemFor($other, $toner)->id, 'actual_quantity' => 0],
                ]),
            ])
            ->assertRedirect(route('warehouse-inventory.edit', $inventory))
            ->assertSessionHasErrors();

        $this->actingAs($user)->from(route('warehouse-inventory.edit', $inventory))
            ->patch(route('warehouse-inventory.complete', $inventory), [
                'selected_count' => 2,
                'items_json' => json_encode([['id' => $item->id, 'actual_quantity' => 6]]),
            ])
            ->assertRedirect(route('warehouse-inventory.edit', $inventory))
            ->assertSessionHasErrors('items');

        $this->assertSame('in_progress', $inventory->fresh()->status);
        $this->assertSame(10, $item->fresh()->actual_quantity);
        $this->assertNothingApplied($paper, 10);
    }

    public function test_quick_inventory_works_without_the_note_key(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);

        $this->actingAs($user)->post(route('warehouse-inventory.process-quick'), [
            'items' => [['id' => $paper->id, 'actual_quantity' => 8]],
        ])->assertRedirect(route('warehouse-inventory.index'))->assertSessionHas('success');

        $this->assertSame(8, $paper->fresh()->quantity);
        $movement = WarehouseMovement::query()->sole();
        $this->assertSame(-2, $movement->quantity);
        $this->assertSame(8, $movement->balance_after);
        $this->assertNull(WarehouseInventoryItem::query()->sole()->note);
    }

    public function test_quick_inventory_measures_against_the_current_stock_not_the_submitted_one(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);

        $paper->update(['quantity' => 6]);

        $response = $this->actingAs($user)->post(route('warehouse-inventory.process-quick'), [
            'selected_count' => 2,
            'items_json' => json_encode([
                ['id' => $paper->id, 'actual_quantity' => 8, 'note' => 'Перераховано', 'system_quantity' => 10],
                ['id' => $toner->id, 'actual_quantity' => 3, 'note' => '', 'system_quantity' => 3],
            ]),
        ]);

        $response->assertRedirect(route('warehouse-inventory.index'));
        $response->assertSessionHas('warning', fn (string $warning): bool => str_contains($warning, 'Папір А4') && ! str_contains($warning, 'Тонер'));

        $inventory = WarehouseInventory::query()->sole();
        $item = $this->itemFor($inventory, $paper);
        $this->assertSame(6, $item->system_quantity);
        $this->assertSame(8, $item->actual_quantity);
        $this->assertSame(2, $item->difference);
        $this->assertSame(8, $paper->fresh()->quantity);

        $movement = WarehouseMovement::query()->sole();
        $this->assertSame($paper->id, $movement->inventory_id);
        $this->assertSame(2, $movement->quantity);
        $this->assertSame(8, $movement->balance_after);

        $this->actingAs($user)->get(route('warehouse-inventory.index'))->assertOk()->assertSee('залишок змінився');
    }

    public function test_quick_inventory_rejects_duplicates_unknown_rows_and_truncated_lists(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);

        $this->actingAs($user)->from(route('warehouse-inventory.quick'))
            ->post(route('warehouse-inventory.process-quick'), ['items' => [
                ['id' => $paper->id, 'actual_quantity' => 8],
                ['id' => $paper->id, 'actual_quantity' => 5],
            ]])
            ->assertRedirect(route('warehouse-inventory.quick'))
            ->assertSessionHasErrors('items');

        $this->actingAs($user)->from(route('warehouse-inventory.quick'))
            ->post(route('warehouse-inventory.process-quick'), ['items' => [['id' => 999999, 'actual_quantity' => 1]]])
            ->assertSessionHasErrors('items.0.id');

        $this->actingAs($user)->from(route('warehouse-inventory.quick'))
            ->post(route('warehouse-inventory.process-quick'), [
                'selected_count' => 3,
                'items_json' => json_encode([['id' => $paper->id, 'actual_quantity' => 8]]),
            ])
            ->assertSessionHasErrors('items');

        $this->actingAs($user)->from(route('warehouse-inventory.quick'))
            ->post(route('warehouse-inventory.process-quick'), ['items_json' => '{not json'])
            ->assertSessionHasErrors(['items_json', 'items']);

        $this->assertSame(0, WarehouseInventory::count());
        $this->assertNothingApplied($paper, 10);
    }

    public function test_a_stock_row_cannot_be_counted_in_two_unfinished_stock_takes(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $first = $this->storeInventory($user, [$paper]);

        $response = $this->actingAs($user)->post(route('warehouse-inventory.store'), [
            'inventory_date' => '2026-12-02',
            'items' => [$paper->id, $toner->id],
        ]);
        $response->assertRedirect(route('warehouse-inventory.index'));
        $response->assertSessionHas('warning');

        $second = WarehouseInventory::query()->latest('id')->firstOrFail();
        $this->assertSame([$toner->id], $second->items()->pluck('inventory_id')->all());

        $this->actingAs($user)->from(route('warehouse-inventory.create'))
            ->post(route('warehouse-inventory.store'), ['inventory_date' => '2026-12-03', 'items' => [$paper->id]])
            ->assertRedirect(route('warehouse-inventory.create'))
            ->assertSessionHasErrors(['items' => 'Усі обрані позиції вже перевіряються в незавершеній інвентаризації '.$first->inventory_number.'. Завершіть або скасуйте її.']);
        $this->assertSame(2, WarehouseInventory::count());

        $this->actingAs($user)->from(route('warehouse-inventory.quick'))
            ->post(route('warehouse-inventory.process-quick'), ['items' => [['id' => $paper->id, 'actual_quantity' => 7]]])
            ->assertRedirect(route('warehouse-inventory.quick'))
            ->assertSessionHasErrors('items');
        $this->assertSame(2, WarehouseInventory::count());
        $this->assertNothingApplied($paper, 10);

        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $first))->assertSessionHas('success');
        $this->actingAs($user)->post(route('warehouse-inventory.process-quick'), ['items' => [['id' => $paper->id, 'actual_quantity' => 7]]])
            ->assertSessionHas('success');
        $this->assertSame(7, $paper->fresh()->quantity);
    }

    public function test_complete_skips_an_item_whose_stock_row_no_longer_exists(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $inventory = $this->storeInventory($user, [$paper, $toner]);
        $this->enterCount($user, $inventory, $paper, 7);
        $this->enterCount($user, $inventory, $toner, 1);

        DB::statement('PRAGMA defer_foreign_keys = ON');
        $this->itemFor($inventory, $toner)->update(['inventory_id' => 999999]);
        $this->assertNull(WarehouseInventoryItem::where('inventory_id', 999999)->sole()->inventoryItem);

        foreach (['warehouse-inventory.show', 'warehouse-inventory.edit'] as $routeName) {
            $this->actingAs($user)->get(route($routeName, $inventory))
                ->assertOk()
                ->assertSee('Папір А4')
                ->assertSee('Позицію видалено');
        }

        $response = $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory));

        $response->assertRedirect(route('warehouse-inventory.show', $inventory));
        $response->assertSessionHas('warning', fn (string $warning): bool => str_contains($warning, 'Пропущено позицій: 1'));
        $this->assertSame('completed', $inventory->fresh()->status);
        $this->assertSame(7, $paper->fresh()->quantity);
        $this->assertSame(3, $toner->fresh()->quantity);
        $this->assertSame(1, WarehouseMovement::count());

        $this->actingAs($user)->get(route('warehouse-inventory.show', $inventory))->assertOk()->assertSee('Позицію видалено');
    }

    public function test_complete_works_after_a_counted_stock_row_was_deleted(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $inventory = $this->storeInventory($user, [$paper, $toner]);
        $this->enterCount($user, $inventory, $paper, 7);
        $this->enterCount($user, $inventory, $toner, 1);

        $toner->delete();

        $this->actingAs($user)->get(route('warehouse-inventory.edit', $inventory))->assertOk();
        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory))->assertSessionHas('success');

        $this->assertSame(7, $paper->fresh()->quantity);
        $this->assertSame(1, WarehouseMovement::count());
        $this->actingAs($user)->get(route('warehouse-inventory.show', $inventory))->assertOk();
    }

    public function test_pages_render_when_the_branch_of_an_item_is_missing(): void
    {
        $user = $this->makeUser('admin');
        $warehouseRow = $this->makeStock('Миючі засоби', 4, [], false);
        $orphan = $this->makeStock('Сканер без філії', 1, ['branch_id' => 987654, 'room_number' => '5'], false);
        $this->assertNull(Branch::find(self::WAREHOUSE_BRANCH_ID));

        $this->actingAs($user)->get(route('warehouse-inventory.quick'))
            ->assertOk()
            ->assertSee('Миючі засоби')
            ->assertSee('Сканер без філії')
            ->assertSee('Без філії');

        $this->actingAs($user)->get(route('warehouse-inventory.create'))->assertOk()->assertSee('Миючі засоби');

        $inventory = $this->storeInventory($user, [$warehouseRow, $orphan]);

        foreach (['warehouse-inventory.show', 'warehouse-inventory.edit'] as $routeName) {
            $this->actingAs($user)->get(route($routeName, $inventory))
                ->assertOk()
                ->assertSee('Миючі засоби')
                ->assertSee('Сканер без філії')
                ->assertSee('Без філії');
        }

        $this->actingAs($user)->get(route('warehouse-inventory.index'))->assertOk()->assertSee($inventory->inventory_number);

        $this->enterCount($user, $inventory, $orphan, 0);
        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory))->assertSessionHas('success');
        $this->actingAs($user)->get(route('warehouse-inventory.show', $inventory))->assertOk()->assertSee('Без філії');
        $this->assertSame(0, $orphan->fresh()->quantity);
    }

    public function test_inventory_numbers_stay_unique_after_deleting_an_inventory(): void
    {
        $user = $this->makeUser();
        $year = now()->format('Y');
        $first = $this->storeInventory($user, [$this->makeStock('Папір А4', 10)]);
        $second = $this->storeInventory($user, [$this->makeStock('Тонер Canon', 3)]);
        $third = $this->storeInventory($user, [$this->makeStock('Ручки', 50)]);

        $this->assertSame("INV-{$year}-000001", $first->inventory_number);
        $this->assertSame("INV-{$year}-000003", $third->inventory_number);

        $second->delete();

        $fourth = $this->storeInventory($user, [$this->makeStock('Олівці', 5)]);
        $this->assertSame("INV-{$year}-000004", $fourth->inventory_number);

        $this->actingAs($user)->post(route('warehouse-inventory.process-quick'), [
            'items' => [['id' => $this->makeStock('Клей', 2)->id, 'actual_quantity' => 2]],
        ])->assertSessionHas('success');

        $numbers = WarehouseInventory::query()->pluck('inventory_number');
        $this->assertCount(4, $numbers);
        $this->assertCount(4, $numbers->unique());
        $this->assertContains("INV-{$year}-000005", $numbers);
    }

    public function test_inventory_number_ignores_other_years_and_foreign_formats(): void
    {
        $user = $this->makeUser();
        $year = now()->format('Y');

        foreach (['INV-2020-000777', 'MANUAL-1', "INV-{$year}-000041"] as $number) {
            WarehouseInventory::create(['inventory_number' => $number, 'user_id' => $user->id, 'status' => 'completed']);
        }

        $this->assertSame("INV-{$year}-000042", WarehouseInventory::nextInventoryNumber());
        $this->assertSame("INV-{$year}-000042", $this->storeInventory($user, [$this->makeStock('Папір А4', 10)])->inventory_number);
    }

    public function test_a_number_taken_by_a_concurrent_request_is_generated_again(): void
    {
        $user = $this->makeUser();
        $existing = $this->storeInventory($user, [$this->makeStock('Папір А4', 10)]);
        $attempts = 0;

        WarehouseInventory::creating(function (WarehouseInventory $inventory) use (&$attempts, $existing): void {
            if ($attempts++ === 0) {
                $inventory->inventory_number = $existing->inventory_number;
            }
        });

        $created = $this->storeInventory($user, [$this->makeStock('Тонер Canon', 3)]);

        $this->assertSame(2, $attempts);
        $this->assertNotSame($existing->inventory_number, $created->inventory_number);
        $this->assertSame(1, $created->items()->count());
        $this->assertSame(2, WarehouseInventory::count());
    }

    public function test_the_dead_update_route_is_gone(): void
    {
        $user = $this->makeUser('admin');
        $inventory = $this->storeInventory($user, [$this->makeStock('Папір А4', 10)]);

        $this->assertFalse(Route::has('warehouse-inventory.update'));
        $this->actingAs($user)->put('/warehouse-inventory/'.$inventory->id, ['notes' => 'x'])->assertStatus(405);
    }

    public function test_cancel_removes_an_unfinished_stock_take_without_touching_stock(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $this->enterCount($user, $inventory, $paper, 7);

        $this->actingAs($user)->delete(route('warehouse-inventory.destroy', $inventory))
            ->assertRedirect(route('warehouse-inventory.index'))
            ->assertSessionHas('success');

        $this->assertSame(0, WarehouseInventory::count());
        $this->assertSame(0, WarehouseInventoryItem::count());
        $this->assertNothingApplied($paper, 10);

        $this->storeInventory($user, [$paper]);
    }

    public function test_a_completed_stock_take_cannot_be_cancelled(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($user, [$paper]);
        $this->enterCount($user, $inventory, $paper, 7);
        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory));

        $this->actingAs($user)->from(route('warehouse-inventory.show', $inventory))
            ->delete(route('warehouse-inventory.destroy', $inventory))
            ->assertRedirect(route('warehouse-inventory.show', $inventory))
            ->assertSessionHasErrors();

        $this->assertSame(1, WarehouseInventory::count());
        $this->assertSame(1, WarehouseInventoryItem::count());
        $this->assertSame(7, $paper->fresh()->quantity);
    }

    public function test_whole_warehouse_scope_is_resolved_on_the_server(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10, ['category' => 'канцтовари']);
        $soap = $this->makeStock('Мило', 4, ['category' => 'миючі засоби']);
        $this->makeStock('Монітор', 1, ['branch_id' => 2, 'room_number' => '12']);

        $this->actingAs($user)->post(route('warehouse-inventory.store'), [
            'inventory_date' => '2026-12-01',
            'scope' => 'warehouse',
        ])->assertRedirect(route('warehouse-inventory.index'))->assertSessionHas('success');

        $inventory = WarehouseInventory::query()->sole();
        $this->assertEqualsCanonicalizing([$paper->id, $soap->id], $inventory->items()->pluck('inventory_id')->all());
        $this->assertSame(10, $this->itemFor($inventory, $paper)->system_quantity);
    }

    public function test_category_scope_takes_only_that_warehouse_category(): void
    {
        $user = $this->makeUser();
        $this->makeStock('Папір А4', 10, ['category' => 'канцтовари']);
        $soap = $this->makeStock('Мило', 4, ['category' => 'миючі засоби']);
        $this->makeStock('Мило у кабінеті', 1, ['branch_id' => 2, 'category' => 'миючі засоби']);

        $this->actingAs($user)->from(route('warehouse-inventory.create'))
            ->post(route('warehouse-inventory.store'), ['inventory_date' => '2026-12-01', 'scope' => 'category'])
            ->assertRedirect(route('warehouse-inventory.create'))
            ->assertSessionHasErrors(['category' => 'Оберіть категорію складу']);

        $this->actingAs($user)->from(route('warehouse-inventory.create'))
            ->post(route('warehouse-inventory.store'), ['inventory_date' => '2026-12-01', 'scope' => 'category', 'category' => 'немає такої'])
            ->assertRedirect(route('warehouse-inventory.create'))
            ->assertSessionHasErrors('items');

        $this->actingAs($user)->from(route('warehouse-inventory.create'))
            ->post(route('warehouse-inventory.store'), ['inventory_date' => '2026-12-01', 'scope' => 'everything'])
            ->assertSessionHasErrors('scope');
        $this->assertSame(0, WarehouseInventory::count());

        $this->actingAs($user)->post(route('warehouse-inventory.store'), [
            'inventory_date' => '2026-12-01',
            'scope' => 'category',
            'category' => 'миючі засоби',
        ])->assertSessionHas('success');

        $this->assertSame([$soap->id], WarehouseInventory::query()->sole()->items()->pluck('inventory_id')->all());
    }

    public function test_a_selection_bigger_than_max_input_vars_travels_as_one_json_field(): void
    {
        $user = $this->makeUser();
        Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID, 'name' => 'Склад']);
        $total = ((int) ini_get('max_input_vars') ?: 1000) + 200;

        foreach (array_chunk(range(1, $total), 300) as $numbers) {
            RoomInventory::query()->insert(array_map(fn (int $number): array => [
                'admin_telegram_id' => 0,
                'branch_id' => self::WAREHOUSE_BRANCH_ID,
                'room_number' => 'Склад',
                'equipment_type' => 'Позиція '.$number,
                'quantity' => $number % 7,
                'unit' => 'шт',
                'created_at' => now(),
            ], $numbers));
        }

        $ids = RoomInventory::query()->orderBy('id')->pluck('id')->all();

        $this->actingAs($user)->post(route('warehouse-inventory.store'), [
            'inventory_date' => '2026-12-01',
            'selected_count' => $total,
            'items_json' => json_encode($ids),
        ])->assertRedirect(route('warehouse-inventory.index'))->assertSessionHas('success');

        $inventory = WarehouseInventory::query()->sole();
        $this->assertSame($total, $inventory->items()->count());
        $this->assertSame(
            (int) RoomInventory::query()->sum('quantity'),
            (int) $inventory->items()->sum('system_quantity')
        );
    }

    public function test_a_truncated_or_oversized_selection_is_reported_not_processed(): void
    {
        $user = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $limit = (int) ini_get('max_input_vars') ?: 1000;

        $this->actingAs($user)->from(route('warehouse-inventory.create'))
            ->post(route('warehouse-inventory.store'), [
                'inventory_date' => '2026-12-01',
                'selected_count' => 2,
                'items' => [$paper->id],
            ])
            ->assertRedirect(route('warehouse-inventory.create'))
            ->assertSessionHasErrors('items');

        $this->actingAs($user)->from(route('warehouse-inventory.create'))
            ->post(route('warehouse-inventory.store'), [
                'inventory_date' => '2026-12-01',
                'items' => array_merge([$paper->id, $toner->id], array_fill(0, $limit, $paper->id)),
            ])
            ->assertRedirect(route('warehouse-inventory.create'))
            ->assertSessionHasErrors('items');

        $this->assertSame(0, WarehouseInventory::count());
        $this->assertSame(0, WarehouseInventoryItem::count());
    }

    public function test_archived_names_with_zero_stock_are_left_out_by_default(): void
    {
        $user = $this->makeUser();
        $active = $this->makeStock('Папір А4', 10);
        $activeEmpty = $this->makeStock('Скріпки', 0);
        $archivedEmpty = $this->makeStock('Дискети', 0, ['archived_at' => now()]);
        $archivedWithStock = $this->makeStock('Картридж старий', 2, ['archived_at' => now()]);

        foreach (['warehouse-inventory.create', 'warehouse-inventory.quick'] as $routeName) {
            $this->actingAs($user)->get(route($routeName))
                ->assertOk()
                ->assertSee('Папір А4')
                ->assertSee('Скріпки')
                ->assertSee('Картридж старий')
                ->assertSee('Архів')
                ->assertDontSee('Дискети');

            $this->actingAs($user)->get(route($routeName, ['with_archived' => 1]))
                ->assertOk()
                ->assertSee('Дискети')
                ->assertSee('Картридж старий');
        }

        $this->actingAs($user)->post(route('warehouse-inventory.store'), [
            'inventory_date' => '2026-12-01',
            'scope' => 'warehouse',
        ])->assertSessionHas('success');

        $inventory = WarehouseInventory::query()->sole();
        $this->assertEqualsCanonicalizing(
            [$active->id, $activeEmpty->id, $archivedWithStock->id],
            $inventory->items()->pluck('inventory_id')->all()
        );

        $this->actingAs($user)->delete(route('warehouse-inventory.destroy', $inventory));

        $this->actingAs($user)->post(route('warehouse-inventory.store'), [
            'inventory_date' => '2026-12-01',
            'scope' => 'warehouse',
            'with_archived' => 1,
        ])->assertSessionHas('success');

        $this->assertContains($archivedEmpty->id, WarehouseInventory::query()->sole()->items()->pluck('inventory_id')->all());
    }

    public function test_an_archived_name_stays_countable_when_selected_explicitly(): void
    {
        $user = $this->makeUser();
        $archivedEmpty = $this->makeStock('Дискети', 0, ['archived_at' => now()]);
        $archivedWithStock = $this->makeStock('Картридж старий', 2, ['archived_at' => now()]);

        $inventory = $this->storeInventory($user, [$archivedEmpty, $archivedWithStock]);
        $this->enterCount($user, $inventory, $archivedEmpty, 3);
        $this->enterCount($user, $inventory, $archivedWithStock, 0);
        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory))->assertSessionHas('success');

        $this->assertSame(3, $archivedEmpty->fresh()->quantity);
        $this->assertSame(0, $archivedWithStock->fresh()->quantity);
        $this->assertTrue($archivedEmpty->fresh()->isArchived());
        $this->assertSame(2, WarehouseMovement::count());
    }

    public function test_create_page_offers_the_server_side_scopes(): void
    {
        $this->makeStock('Папір А4', 10, ['category' => 'канцтовари']);
        $this->makeStock('Мило', 4, ['category' => 'миючі засоби']);

        $response = $this->actingAs($this->makeUser('admin'))->get(route('warehouse-inventory.create'));

        $response->assertOk();
        $response->assertSee('name="scope" value="warehouse"', false);
        $response->assertSee('name="scope" value="category"', false);
        $response->assertSee('name="items_json"', false);
        $response->assertSee('name="selected_count"', false);
        $response->assertSee('канцтовари (1)');
        $response->assertSee('Увесь склад');
    }

    public function test_validation_messages_are_ukrainian_and_fall_back_to_the_inventory_list(): void
    {
        $response = $this->actingAs($this->makeUser())->post(route('warehouse-inventory.store'), ['items' => ['abc']]);

        $response->assertRedirect(route('warehouse-inventory.index'));
        $response->assertSessionHasErrors([
            'inventory_date' => 'Вкажіть дату проведення',
            'items.0' => 'Некоректна позиція',
        ]);
    }

    #[DataProvider('warehouseRoles')]
    public function test_warehouse_roles_can_run_the_whole_flow(string $role): void
    {
        $user = $this->makeUser($role);
        $paper = $this->makeStock('Папір А4', 10);
        $toner = $this->makeStock('Тонер Canon', 3);
        $inventory = $this->storeInventory($user, [$paper]);
        $item = $this->itemFor($inventory, $paper);

        $this->actingAs($user)->get(route('warehouse-inventory.edit', $inventory))->assertOk();
        $this->actingAs($user)->patchJson(route('warehouse-inventory.update-item', [$inventory, $item]), ['actual_quantity' => 9])->assertOk();
        $this->actingAs($user)->patchJson(route('warehouse-inventory.update-items', $inventory), ['items' => [['id' => $item->id, 'actual_quantity' => 8]]])->assertOk();
        $this->actingAs($user)->patch(route('warehouse-inventory.complete', $inventory))->assertSessionHas('success');
        $this->actingAs($user)->post(route('warehouse-inventory.process-quick'), ['items' => [['id' => $toner->id, 'actual_quantity' => 2]]])->assertSessionHas('success');

        $cancellable = $this->storeInventory($user, [$toner]);
        $this->actingAs($user)->delete(route('warehouse-inventory.destroy', $cancellable))->assertSessionHas('success');

        $this->assertSame(8, $paper->fresh()->quantity);
        $this->assertSame(2, $toner->fresh()->quantity);
    }

    public function test_director_is_forbidden_everywhere_in_the_flow(): void
    {
        $keeper = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($keeper, [$paper]);
        $item = $this->itemFor($inventory, $paper);
        $director = $this->makeUser('director');
        $this->actingAs($director);

        $this->get(route('warehouse-inventory.quick'))->assertForbidden();
        $this->get(route('warehouse-inventory.show', $inventory))->assertForbidden();
        $this->get(route('warehouse-inventory.edit', $inventory))->assertForbidden();
        $this->post(route('warehouse-inventory.store'), ['inventory_date' => '2026-12-01', 'scope' => 'warehouse'])->assertForbidden();
        $this->post(route('warehouse-inventory.process-quick'), ['items' => [['id' => $paper->id, 'actual_quantity' => 1]]])->assertForbidden();
        $this->patchJson(route('warehouse-inventory.update-item', [$inventory, $item]), ['actual_quantity' => 1])->assertForbidden();
        $this->patchJson(route('warehouse-inventory.update-items', $inventory), ['items' => [['id' => $item->id, 'actual_quantity' => 1]]])->assertForbidden();
        $this->patch(route('warehouse-inventory.complete', $inventory))->assertForbidden();
        $this->delete(route('warehouse-inventory.destroy', $inventory))->assertForbidden();

        $this->assertSame(1, WarehouseInventory::count());
        $this->assertSame('in_progress', $inventory->fresh()->status);
        $this->assertSame(10, $item->fresh()->actual_quantity);
        $this->assertNothingApplied($paper, 10);
    }

    public function test_deactivated_keeper_cannot_complete(): void
    {
        $keeper = $this->makeUser();
        $paper = $this->makeStock('Папір А4', 10);
        $inventory = $this->storeInventory($keeper, [$paper]);
        $this->enterCount($keeper, $inventory, $paper, 7);
        $keeper->update(['is_active' => false]);

        $this->actingAs($keeper)->patch(route('warehouse-inventory.complete', $inventory))->assertRedirect(route('login'));

        $this->assertSame('in_progress', $inventory->fresh()->status);
        $this->assertNothingApplied($paper, 10);
    }
}
