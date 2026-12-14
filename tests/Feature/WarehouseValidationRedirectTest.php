<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\RoomInventory;
use App\Models\User;
use App\Models\WarehouseMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WarehouseValidationRedirectTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
     */
    public static function invalidSubmissions(): array
    {
        return [
            'issue by name without quantity' => ['warehouse.issue-by-name', ['equipment_type' => 'Ручки'], 'quantity'],
            'issue by name with zero quantity' => ['warehouse.issue-by-name', ['equipment_type' => 'Ручки', 'quantity' => 0], 'quantity'],
            'receipt by name without name' => ['warehouse.receipt-by-name', ['quantity' => 2], 'equipment_type'],
            'batch issue without items' => ['warehouse.issue-batch', ['destination_room_number' => '204'], 'items'],
        ];
    }

    private function makeUser(string $role = 'warehouse_keeper'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function makeWarehouseItem(int $quantity = 10, string $equipmentType = 'Ручки'): RoomInventory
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
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidSubmissions')]
    public function test_validation_failure_without_referer_falls_back_to_warehouse_index(string $routeName, array $payload, string $errorKey): void
    {
        $item = $this->makeWarehouseItem();

        $response = $this->actingAs($this->makeUser())->post(route($routeName), $payload);

        $response->assertRedirect(route('warehouse.index'));
        $response->assertSessionHasErrors($errorKey);
        $this->assertEquals(10, $item->fresh()->quantity);
        $this->assertSame(0, WarehouseMovement::count());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidSubmissions')]
    public function test_validation_failure_returns_to_the_page_the_form_was_sent_from(string $routeName, array $payload, string $errorKey): void
    {
        $this->makeWarehouseItem();
        $byNameUrl = route('warehouse.show-by-name', ['name' => 'Ручки']);

        $response = $this->actingAs($this->makeUser())->from($byNameUrl)->post(route($routeName), $payload);

        $response->assertRedirect($byNameUrl);
        $response->assertSessionHasErrors($errorKey);
    }

    public function test_validation_messages_are_ukrainian(): void
    {
        $response = $this->actingAs($this->makeUser())
            ->post(route('warehouse.issue-by-name'), ['equipment_type' => 'Ручки', 'quantity' => 0]);

        $response->assertSessionHasErrors(['quantity' => 'Кількість має бути не менше 1']);
    }

    public function test_batch_issue_requires_transfer_destination_when_old_equipment_is_transferred(): void
    {
        $item = $this->makeWarehouseItem();

        $response = $this->actingAs($this->makeUser())->post(route('warehouse.issue-batch'), [
            'destination_branch_id' => Branch::factory()->create()->id,
            'destination_room_number' => '204',
            'items' => [['inventory_id' => $item->id, 'quantity' => 1]],
            'replace_action' => 'transfer',
        ]);

        $response->assertRedirect(route('warehouse.index'));
        $response->assertSessionHasErrors(['replace_to_branch_id', 'replace_to_room_number']);
        $this->assertEquals(10, $item->fresh()->quantity);
    }

    public function test_valid_submissions_still_change_stock(): void
    {
        $item = $this->makeWarehouseItem();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->post(route('warehouse.issue-by-name'), ['equipment_type' => 'Ручки', 'quantity' => 3, 'issued_to' => 'Петренко'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)
            ->post(route('warehouse.receipt-by-name'), ['equipment_type' => 'Ручки', 'quantity' => 5, 'document_number' => 'Н-12'])
            ->assertSessionHasNoErrors();

        $this->assertEquals(12, $item->fresh()->quantity);
        $this->assertSame(2, WarehouseMovement::count());
    }

    public function test_director_is_forbidden(): void
    {
        $item = $this->makeWarehouseItem();

        $this->actingAs($this->makeUser('director'))
            ->post(route('warehouse.issue-by-name'), ['equipment_type' => 'Ручки', 'quantity' => 3])
            ->assertForbidden();

        $this->assertEquals(10, $item->fresh()->quantity);
    }
}
