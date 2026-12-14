<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WarehouseInventory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StockTablesSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const ITEMS_TABLE = 'warehouse_inventory_items';

    private function alignMigration(): Migration
    {
        return require database_path('migrations/2026_12_13_215534_align_warehouse_inventory_items_table_columns.php');
    }

    /**
     * Recreate the table the way the production dump has it: quantities only, no link columns.
     */
    private function recreateItemsTableInProductionShape(): void
    {
        Schema::drop(self::ITEMS_TABLE);

        Schema::create(self::ITEMS_TABLE, function (Blueprint $table) {
            $table->id();
            $table->integer('system_quantity');
            $table->integer('actual_quantity');
            $table->integer('difference');
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    /**
     * @return array<int, string>
     */
    private function inventoryIdForeignTables(): array
    {
        return collect(Schema::getForeignKeys(self::ITEMS_TABLE))
            ->filter(fn (array $foreignKey): bool => $foreignKey['columns'] === ['inventory_id'])
            ->pluck('foreign_table')
            ->values()
            ->all();
    }

    public function test_password_reset_tokens_table_matches_the_password_broker_config(): void
    {
        $this->assertSame('password_reset_tokens', config('auth.passwords.users.table'));
        $this->assertTrue(Schema::hasColumns('password_reset_tokens', ['email', 'token', 'created_at']));
    }

    public function test_sessions_table_exists_for_the_database_session_driver(): void
    {
        $this->assertTrue(Schema::hasColumns(
            config('session.table'),
            ['id', 'user_id', 'ip_address', 'user_agent', 'payload', 'last_activity']
        ));
    }

    public function test_inventory_items_table_links_to_the_inventory_and_to_room_inventory(): void
    {
        $this->assertTrue(Schema::hasColumns(self::ITEMS_TABLE, [
            'id', 'warehouse_inventory_id', 'inventory_id', 'system_quantity', 'actual_quantity', 'difference', 'note',
        ]));
        $this->assertFalse(Schema::hasColumn(self::ITEMS_TABLE, 'warehouse_item_id'));
        $this->assertSame(['room_inventory'], $this->inventoryIdForeignTables());
    }

    public function test_align_migration_adds_link_columns_to_an_empty_production_shaped_table(): void
    {
        $this->recreateItemsTableInProductionShape();

        $this->alignMigration()->up();

        $this->assertTrue(Schema::hasColumns(self::ITEMS_TABLE, ['warehouse_inventory_id', 'inventory_id']));
        $this->assertSame(['room_inventory'], $this->inventoryIdForeignTables());
    }

    public function test_align_migration_keeps_existing_rows_and_adds_nullable_columns(): void
    {
        $this->recreateItemsTableInProductionShape();
        DB::table(self::ITEMS_TABLE)->insert(['system_quantity' => 5, 'actual_quantity' => 4, 'difference' => -1]);

        $this->alignMigration()->up();

        $row = DB::table(self::ITEMS_TABLE)->first();
        $this->assertSame(1, DB::table(self::ITEMS_TABLE)->count());
        $this->assertEquals(4, $row->actual_quantity);
        $this->assertNull($row->warehouse_inventory_id);
        $this->assertNull($row->inventory_id);
    }

    public function test_align_migration_rebuilds_the_legacy_shape(): void
    {
        Schema::drop(self::ITEMS_TABLE);
        Schema::create(self::ITEMS_TABLE, function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_id')->constrained('warehouse_inventories')->onDelete('cascade');
            $table->foreignId('warehouse_item_id')->constrained('warehouse_items');
            $table->integer('system_quantity');
            $table->integer('actual_quantity');
            $table->integer('difference');
            $table->text('note')->nullable();
            $table->timestamps();
        });

        $this->alignMigration()->up();

        $this->assertFalse(Schema::hasColumn(self::ITEMS_TABLE, 'warehouse_item_id'));
        $this->assertTrue(Schema::hasColumn(self::ITEMS_TABLE, 'warehouse_inventory_id'));
        $this->assertSame(['room_inventory'], $this->inventoryIdForeignTables());
    }

    public function test_align_migration_does_not_touch_a_table_that_is_already_in_shape(): void
    {
        $inventory = WarehouseInventory::create([
            'user_id' => User::factory()->create()->id,
            'inventory_date' => today()->toDateString(),
            'status' => 'in_progress',
        ]);
        $columnsBefore = Schema::getColumnListing(self::ITEMS_TABLE);

        $this->alignMigration()->up();

        $this->assertSame($columnsBefore, Schema::getColumnListing(self::ITEMS_TABLE));
        $this->assertTrue($inventory->fresh()->exists);
    }
}
