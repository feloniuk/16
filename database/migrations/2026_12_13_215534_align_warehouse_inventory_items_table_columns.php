<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'warehouse_inventory_items';

    /**
     * Bring warehouse_inventory_items to the shape the application code works with:
     * warehouse_inventory_id -> warehouse_inventories, inventory_id -> room_inventory.
     *
     * Depending on its history the table is found in one of several broken shapes
     * (no link columns at all, a leftover warehouse_item_id, inventory_id pointing at
     * warehouse_inventories). An empty table is rebuilt, a table with rows only gets
     * the missing columns added as nullable, a table already in shape is left alone.
     */
    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || $this->hasExpectedShape()) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            $this->addMissingColumns();

            return;
        }

        Schema::drop(self::TABLE);

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_inventory_id')->constrained('warehouse_inventories')->cascadeOnDelete();
            $table->foreignId('inventory_id')->constrained('room_inventory')->cascadeOnDelete();
            $table->integer('system_quantity');
            $table->integer('actual_quantity');
            $table->integer('difference');
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Intentionally empty: the previous shapes were broken and are not worth restoring.
     */
    public function down(): void {}

    private function hasExpectedShape(): bool
    {
        if (! Schema::hasColumns(self::TABLE, ['warehouse_inventory_id', 'inventory_id'])) {
            return false;
        }

        if (Schema::hasColumn(self::TABLE, 'warehouse_item_id')) {
            return false;
        }

        foreach (Schema::getForeignKeys(self::TABLE) as $foreignKey) {
            if ($foreignKey['columns'] === ['inventory_id'] && $foreignKey['foreign_table'] !== 'room_inventory') {
                return false;
            }
        }

        return true;
    }

    private function addMissingColumns(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table) {
            if (! Schema::hasColumn(self::TABLE, 'warehouse_inventory_id')) {
                $table->foreignId('warehouse_inventory_id')->nullable()->constrained('warehouse_inventories')->cascadeOnDelete();
            }

            if (! Schema::hasColumn(self::TABLE, 'inventory_id')) {
                $table->foreignId('inventory_id')->nullable()->constrained('room_inventory')->cascadeOnDelete();
            }
        });
    }
};
