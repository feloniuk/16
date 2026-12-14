<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\RoomInventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseRedirectFallbackTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    private function makeKeeper(): User
    {
        return User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true]);
    }

    private function makeWarehouseItem(int $quantity = 10, string $equipmentType = 'Папір А4'): RoomInventory
    {
        if (! Branch::find(self::WAREHOUSE_BRANCH_ID)) {
            Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID]);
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
     * @return array<string, mixed>
     */
    private function batchPayload(RoomInventory $item, int $quantity): array
    {
        return [
            'destination_branch_id' => Branch::factory()->create()->id,
            'destination_room_number' => '204',
            'items' => [['inventory_id' => $item->id, 'quantity' => $quantity]],
        ];
    }

    public function test_batch_issue_returns_to_the_page_it_was_submitted_from(): void
    {
        $item = $this->makeWarehouseItem();

        $response = $this->actingAs($this->makeKeeper())
            ->from(route('warehouse.show', $item))
            ->post(route('warehouse.issue-batch'), $this->batchPayload($item, 2));

        $response->assertRedirect(route('warehouse.show', $item));
        $response->assertSessionHas('success');
        $this->assertEquals(8, $item->fresh()->quantity);
    }

    public function test_batch_issue_without_referer_falls_back_to_warehouse_index(): void
    {
        $item = $this->makeWarehouseItem();

        $response = $this->actingAs($this->makeKeeper())
            ->post(route('warehouse.issue-batch'), $this->batchPayload($item, 2));

        $response->assertRedirect(route('warehouse.index'));
        $response->assertSessionHas('success');
    }

    public function test_failed_batch_issue_without_referer_falls_back_to_warehouse_index_with_errors(): void
    {
        $item = $this->makeWarehouseItem(1);

        $response = $this->actingAs($this->makeKeeper())
            ->post(route('warehouse.issue-batch'), $this->batchPayload($item, 5));

        $response->assertRedirect(route('warehouse.index'));
        $response->assertSessionHasErrors('items');
        $this->assertEquals(1, $item->fresh()->quantity);
    }

    public function test_issue_and_receipt_by_name_without_referer_fall_back_to_warehouse_index(): void
    {
        $item = $this->makeWarehouseItem(10, 'Ручки');
        $keeper = $this->makeKeeper();

        $this->actingAs($keeper)
            ->post(route('warehouse.issue-by-name'), ['equipment_type' => 'Ручки', 'quantity' => 3])
            ->assertRedirect(route('warehouse.index'))
            ->assertSessionHas('success');

        $this->actingAs($keeper)
            ->post(route('warehouse.receipt-by-name'), ['equipment_type' => 'Ручки', 'quantity' => 5])
            ->assertRedirect(route('warehouse.index'))
            ->assertSessionHas('success');

        $this->assertEquals(12, $item->fresh()->quantity);
    }

    public function test_issue_by_name_returns_to_the_by_name_page_it_was_submitted_from(): void
    {
        $this->makeWarehouseItem(10, 'Ручки');
        $byNameUrl = route('warehouse.show-by-name', ['name' => 'Ручки']);

        $response = $this->actingAs($this->makeKeeper())
            ->from($byNameUrl)
            ->post(route('warehouse.issue-by-name'), ['equipment_type' => 'Ручки', 'quantity' => 3]);

        $response->assertRedirect($byNameUrl);
    }

    public function test_archive_and_restore_errors_without_referer_fall_back_to_warehouse_index(): void
    {
        $keeper = $this->makeKeeper();

        $this->actingAs($keeper)
            ->post(route('warehouse.archive-by-name'), ['equipment_type' => 'Неіснуюче'])
            ->assertRedirect(route('warehouse.index'))
            ->assertSessionHas('error');

        $this->actingAs($keeper)
            ->post(route('warehouse.restore-by-name'), ['equipment_type' => 'Неіснуюче'])
            ->assertRedirect(route('warehouse.index'))
            ->assertSessionHas('error');
    }

    public function test_archived_single_item_issue_without_referer_falls_back_to_item_page(): void
    {
        $item = $this->makeWarehouseItem();
        $item->update(['archived_at' => now()]);

        $response = $this->actingAs($this->makeKeeper())
            ->post(route('warehouse.issue', $item), ['quantity' => 1]);

        $response->assertRedirect(route('warehouse.show', $item));
        $response->assertSessionHas('error');
        $this->assertEquals(10, $item->fresh()->quantity);
    }
}
