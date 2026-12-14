<?php

namespace App\Services;

use App\Models\RoomInventory;
use App\Models\User;
use App\Models\WarehouseInventory;
use App\Models\WarehouseInventoryItem;
use App\Models\WarehouseMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Stock-take (інвентаризація складу): every change of room_inventory.quantity made by this
 * flow goes through here, under row locks, and leaves a warehouse_movements row.
 *
 * Rules:
 * - A stock-take snapshots system_quantity when it is created. The count finds a discrepancy
 *   (actual - system); completion applies that discrepancy to the stock as it is at that moment,
 *   so issues and receipts made in between survive. Stock never goes below zero.
 * - A quick stock-take counts and writes in one step: the stock becomes the counted quantity,
 *   the discrepancy is measured against the locked current stock.
 * - A stock row can be in only one unfinished stock-take at a time, otherwise the same
 *   shortage would be applied twice.
 * - Archived names with zero stock are left out by default, archived names that still have
 *   stock are always countable.
 *
 * Refusals are thrown as \DomainException with a message ready to be shown to the user.
 *
 * @phpstan-type CountLine array{id: int|string, actual_quantity: int|string, note?: string|null, system_quantity?: int|string|null}
 */
class WarehouseStockTakeService
{
    public const WAREHOUSE_BRANCH_ID = 6;

    private const CHUNK_SIZE = 500;

    private const NUMBER_ATTEMPTS = 5;

    private const TRANSACTION_ATTEMPTS = 3;

    private const NAMES_IN_MESSAGE = 5;

    /**
     * Stock rows offered for counting.
     *
     * @return Builder<RoomInventory>
     */
    public function countableQuery(bool $withArchivedEmpty = false): Builder
    {
        return RoomInventory::query()->when(! $withArchivedEmpty, function (Builder $query): void {
            $query->where(function (Builder $query): void {
                $query->whereNull('archived_at')->orWhere('quantity', '>', 0);
            });
        });
    }

    /**
     * Ids of the countable warehouse rows, optionally of one category.
     *
     * @return array<int, int>
     */
    public function warehouseItemIds(?string $category = null, bool $withArchivedEmpty = false): array
    {
        return $this->countableQuery($withArchivedEmpty)
            ->where('branch_id', self::WAREHOUSE_BRANCH_ID)
            ->when($category !== null, fn (Builder $query) => $query->where('category', $category))
            ->pluck('id')
            ->all();
    }

    /**
     * Ids of the given list that have no room_inventory row.
     *
     * @param  array<int, int|string>  $ids
     * @return array<int, int>
     */
    public function missingStockIds(array $ids): array
    {
        $ids = collect($ids)->map(fn ($id): int => (int) $id)->unique()->values();
        $existing = collect();

        foreach ($ids->chunk(self::CHUNK_SIZE) as $chunk) {
            $existing = $existing->merge(RoomInventory::query()->whereIn('id', $chunk->all())->pluck('id'));
        }

        return $ids->diff($existing)->values()->all();
    }

    /**
     * Open a stock-take over the given stock rows, snapshotting their current quantity.
     * Rows already counted in another unfinished stock-take are skipped and reported.
     *
     * @param  array<int, int|string>  $stockIds
     * @return array{inventory: WarehouseInventory, skipped: int}
     */
    public function start(User $user, string $inventoryDate, ?string $notes, array $stockIds): array
    {
        return DB::transaction(function () use ($user, $inventoryDate, $notes, $stockIds): array {
            $stock = $this->lockStock($stockIds);

            if ($stock->isEmpty()) {
                throw new \DomainException('Не знайдено жодної позиції для інвентаризації');
            }

            $busy = $this->openStockTakeNumbers($stock->keys()->all());
            $free = $stock->except($busy->keys()->all());

            if ($free->isEmpty()) {
                throw new \DomainException(
                    'Усі обрані позиції вже перевіряються в незавершеній інвентаризації '
                    .$busy->unique()->take(self::NAMES_IN_MESSAGE)->implode(', ')
                    .'. Завершіть або скасуйте її.'
                );
            }

            $inventory = $this->createHeader([
                'user_id' => $user->id,
                'inventory_date' => $inventoryDate,
                'notes' => $notes,
                'status' => WarehouseInventory::STATUS_IN_PROGRESS,
            ]);

            $now = now();

            foreach ($free->chunk(self::CHUNK_SIZE) as $chunk) {
                WarehouseInventoryItem::query()->insert($chunk->map(fn (RoomInventory $row): array => [
                    'warehouse_inventory_id' => $inventory->id,
                    'inventory_id' => $row->id,
                    'system_quantity' => (int) $row->quantity,
                    'actual_quantity' => (int) $row->quantity,
                    'difference' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->values()->all());
            }

            return ['inventory' => $inventory, 'skipped' => $busy->count()];
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Store counted quantities of an unfinished stock-take. Stock is not touched.
     *
     * @param  array<int, CountLine>  $lines
     * @return Collection<int, WarehouseInventoryItem> the updated rows
     */
    public function saveCounts(WarehouseInventory $inventory, array $lines): Collection
    {
        return DB::transaction(function () use ($inventory, $lines): Collection {
            $locked = $this->lockInProgress($inventory);

            return $this->applyCounts($locked, $lines);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Finish a stock-take: optionally store the last counts, then apply every discrepancy
     * to the current stock. Safe against repeated and concurrent calls.
     *
     * @param  array<int, CountLine>  $lines
     * @return array{adjusted: int, clamped: array<int, string>, unchanged: array<int, string>, missing: int}
     */
    public function complete(WarehouseInventory $inventory, User $user, array $lines = []): array
    {
        return DB::transaction(function () use ($inventory, $user, $lines): array {
            $locked = $this->lockInProgress($inventory);
            $this->applyCounts($locked, $lines);

            $items = $locked->items()->orderBy('inventory_id')->get();
            $stock = $this->lockStock($items->pluck('inventory_id')->filter()->all());
            $summary = ['adjusted' => 0, 'clamped' => [], 'unchanged' => [], 'missing' => 0];

            foreach ($items as $item) {
                $discrepancy = $item->actual_quantity - $item->system_quantity;

                if ($item->difference !== $discrepancy) {
                    $item->update(['difference' => $discrepancy]);
                }

                if ($discrepancy === 0) {
                    continue;
                }

                $row = $stock->get($item->inventory_id);

                if ($row === null) {
                    $summary['missing']++;

                    continue;
                }

                $current = (int) $row->quantity;
                $newBalance = max(0, $current + $discrepancy);
                $applied = $newBalance - $current;

                if ($applied !== $discrepancy) {
                    $summary[$applied === 0 ? 'unchanged' : 'clamped'][] = (string) $row->equipment_type;
                }

                if ($applied === 0) {
                    continue;
                }

                $note = "Інвентаризація #{$locked->inventory_number}: за обліком {$item->system_quantity}, фактично {$item->actual_quantity}";

                if ($current !== $item->system_quantity) {
                    $note .= ", залишок на момент завершення {$current}";
                }

                if ($applied !== $discrepancy) {
                    $note .= ". Розбіжність {$discrepancy} застосовано частково ({$applied}): залишок не може бути від'ємним";
                }

                $this->writeStock($row, $applied, $newBalance, $user, $note.($item->note ? " - {$item->note}" : ''), $locked->inventory_date->toDateString());
                $summary['adjusted']++;
            }

            $locked->update(['status' => WarehouseInventory::STATUS_COMPLETED]);
            $inventory->setRawAttributes($locked->getAttributes(), true);

            return $summary;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Count and write in one step. The discrepancy is measured against the locked current
     * stock; a system_quantity sent by the form is only used to report that the stock moved
     * while the page was open.
     *
     * @param  array<int, CountLine>  $lines
     * @return array{inventory: WarehouseInventory, adjusted: int, moved: array<int, string>}
     */
    public function quick(User $user, ?string $notes, array $lines): array
    {
        return DB::transaction(function () use ($user, $notes, $lines): array {
            $lines = collect($lines)->keyBy(fn (array $line): int => (int) $line['id']);
            $stock = $this->lockStock($lines->keys()->all());

            if ($stock->count() !== $lines->count()) {
                throw new \DomainException('Частину позицій не знайдено: оновіть сторінку та повторіть підрахунок');
            }

            $busy = $this->openStockTakeNumbers($stock->keys()->all());

            if ($busy->isNotEmpty()) {
                throw new \DomainException(
                    'Ці позиції вже перевіряються в незавершеній інвентаризації ('.$busy->unique()->take(self::NAMES_IN_MESSAGE)->implode(', ').'): '
                    .$this->names($stock->only($busy->keys()->all())->pluck('equipment_type')->all())
                    .'. Завершіть або скасуйте її, або приберіть ці позиції.'
                );
            }

            $today = now()->toDateString();
            $inventory = $this->createHeader([
                'user_id' => $user->id,
                'inventory_date' => $today,
                'notes' => $notes,
                'status' => WarehouseInventory::STATUS_COMPLETED,
            ]);
            $summary = ['inventory' => $inventory, 'adjusted' => 0, 'moved' => []];

            foreach ($stock as $row) {
                $line = $lines->get($row->id);
                $current = (int) $row->quantity;
                $actual = (int) $line['actual_quantity'];
                $difference = $actual - $current;
                $lineNote = $line['note'] ?? null;

                WarehouseInventoryItem::create([
                    'warehouse_inventory_id' => $inventory->id,
                    'inventory_id' => $row->id,
                    'system_quantity' => $current,
                    'actual_quantity' => $actual,
                    'difference' => $difference,
                    'note' => $lineNote,
                ]);

                if (isset($line['system_quantity']) && (int) $line['system_quantity'] !== $current) {
                    $summary['moved'][] = (string) $row->equipment_type;
                }

                if ($difference === 0) {
                    continue;
                }

                $note = "Швидка інвентаризація #{$inventory->inventory_number}: за обліком {$current}, фактично {$actual}";
                $this->writeStock($row, $difference, $actual, $user, $note.($lineNote ? " - {$lineNote}" : ''), $today);
                $summary['adjusted']++;
            }

            return $summary;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Drop an unfinished stock-take. Nothing was applied to the stock yet, so nothing is reverted.
     */
    public function cancel(WarehouseInventory $inventory): void
    {
        DB::transaction(function () use ($inventory): void {
            $locked = $this->lockInProgress($inventory);
            $locked->items()->delete();
            $locked->delete();
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * @param  array<int, string>  $names
     */
    public function names(array $names): string
    {
        $names = array_values(array_unique($names));
        $shown = implode(', ', array_slice($names, 0, self::NAMES_IN_MESSAGE));
        $rest = count($names) - self::NAMES_IN_MESSAGE;

        return $rest > 0 ? "{$shown} та ще {$rest}" : $shown;
    }

    private function lockInProgress(WarehouseInventory $inventory): WarehouseInventory
    {
        $locked = WarehouseInventory::query()->whereKey($inventory->getKey())->lockForUpdate()->first();

        if ($locked === null) {
            throw new \DomainException('Інвентаризацію не знайдено: можливо, її скасували');
        }

        if (! $locked->isInProgress()) {
            throw new \DomainException('Інвентаризація вже завершена');
        }

        return $locked;
    }

    /**
     * Lock the stock rows in id order (one order everywhere keeps concurrent requests from deadlocking).
     *
     * @param  array<int, int|string>  $ids
     * @return Collection<int, RoomInventory> keyed by id
     */
    private function lockStock(array $ids): Collection
    {
        $rows = collect();
        $ids = collect($ids)->map(fn ($id): int => (int) $id)->unique()->sort()->values();

        foreach ($ids->chunk(self::CHUNK_SIZE) as $chunk) {
            RoomInventory::query()
                ->whereIn('id', $chunk->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->each(fn (RoomInventory $row) => $rows->put($row->id, $row));
        }

        return $rows;
    }

    /**
     * Stock rows of the list that sit in an unfinished stock-take. Call it only after the rows are locked.
     *
     * @param  array<int, int>  $stockIds
     * @return Collection<int, string> stock id => number of the unfinished stock-take
     */
    private function openStockTakeNumbers(array $stockIds): Collection
    {
        return WarehouseInventoryItem::query()
            ->join('warehouse_inventories', 'warehouse_inventories.id', '=', 'warehouse_inventory_items.warehouse_inventory_id')
            ->where('warehouse_inventories.status', WarehouseInventory::STATUS_IN_PROGRESS)
            ->whereNotNull('warehouse_inventory_items.inventory_id')
            ->pluck('warehouse_inventories.inventory_number', 'warehouse_inventory_items.inventory_id')
            ->only($stockIds);
    }

    /**
     * @param  array<int, CountLine>  $lines
     * @return Collection<int, WarehouseInventoryItem>
     */
    private function applyCounts(WarehouseInventory $inventory, array $lines): Collection
    {
        if ($lines === []) {
            return collect();
        }

        $items = $inventory->items()->get()->keyBy('id');
        $updated = collect();

        foreach ($lines as $line) {
            $item = $items->get((int) $line['id']);

            if ($item === null) {
                throw new \DomainException('Позиція не належить цій інвентаризації: оновіть сторінку');
            }

            $actual = (int) $line['actual_quantity'];
            $item->fill([
                'actual_quantity' => $actual,
                'difference' => $actual - $item->system_quantity,
            ]);

            if (array_key_exists('note', $line)) {
                $item->note = $line['note'];
            }

            $item->save();
            $updated->push($item);
        }

        return $updated;
    }

    private function writeStock(RoomInventory $row, int $delta, int $newBalance, User $user, string $note, string $operationDate): void
    {
        $row->update(['quantity' => $newBalance]);

        WarehouseMovement::create([
            'user_id' => $user->id,
            'inventory_id' => $row->id,
            'type' => 'inventory',
            'quantity' => $delta,
            'balance_after' => $newBalance,
            'note' => $note,
            'operation_date' => $operationDate,
        ]);
    }

    /**
     * Create the stock-take header; a number taken by a concurrent request is generated again.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createHeader(array $attributes): WarehouseInventory
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): WarehouseInventory => WarehouseInventory::create($attributes));
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= self::NUMBER_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }
}
