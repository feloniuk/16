<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompleteWarehouseInventoryRequest;
use App\Http\Requests\ProcessQuickWarehouseInventoryRequest;
use App\Http\Requests\SaveWarehouseInventoryCountsRequest;
use App\Http\Requests\StoreWarehouseInventoryRequest;
use App\Http\Requests\UpdateWarehouseInventoryItemRequest;
use App\Models\RoomInventory;
use App\Models\WarehouseInventory;
use App\Services\WarehouseStockTakeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Stock-take of the warehouse (інвентаризація складу). All stock changes are made by
 * WarehouseStockTakeService; this controller only routes input and messages.
 */
class WarehouseInventoryController extends Controller
{
    public function __construct(private WarehouseStockTakeService $stockTake) {}

    public function index(Request $request): View
    {
        $query = WarehouseInventory::with('user')->withCount([
            'items',
            'items as discrepancies_count' => fn (Builder $items) => $items->where('difference', '!=', 0),
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('date_from')) {
            $query->where('inventory_date', '>=', $request->string('date_from')->toString());
        }

        if ($request->filled('date_to')) {
            $query->where('inventory_date', '<=', $request->string('date_to')->toString());
        }

        $inventories = $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate(20);
        $inventories->appends($request->query());

        return view('warehouse-inventory.index', compact('inventories'));
    }

    public function show(WarehouseInventory $inventory): View
    {
        $inventory->load(['items.inventoryItem.branch', 'user']);

        return view('warehouse-inventory.show', compact('inventory'));
    }

    public function create(Request $request): View
    {
        $withArchived = $request->boolean('with_archived');

        $inventoryItems = $this->stockTake->countableQuery($withArchived)
            ->with('branch')
            ->orderBy('branch_id')
            ->orderBy('equipment_type')
            ->get();

        $warehouseItems = $inventoryItems->where('branch_id', WarehouseStockTakeService::WAREHOUSE_BRANCH_ID);

        return view('warehouse-inventory.create', [
            'inventoryItems' => $inventoryItems,
            'withArchived' => $withArchived,
            'hiddenArchivedCount' => $withArchived ? 0 : RoomInventory::query()->archived()->where('quantity', '<=', 0)->count(),
            'warehouseCount' => $warehouseItems->count(),
            'warehouseCategories' => $warehouseItems->whereNotNull('category')->countBy('category')->sortKeys(),
        ]);
    }

    public function store(StoreWarehouseInventoryRequest $request): RedirectResponse
    {
        try {
            $result = $this->stockTake->start(
                $request->user(),
                $request->validated('inventory_date'),
                $request->validated('notes'),
                $request->stockIds($this->stockTake),
            );
        } catch (\DomainException $exception) {
            return back()->withInput($request->except('items', 'items_json'))->withErrors(['items' => $exception->getMessage()]);
        }

        $redirect = redirect()->route('warehouse-inventory.index')->with('success', 'Інвентаризацію створено');

        if ($result['skipped'] > 0) {
            $redirect->with('warning', "Пропущено позицій: {$result['skipped']} — вони вже перевіряються в іншій незавершеній інвентаризації.");
        }

        return $redirect;
    }

    public function edit(WarehouseInventory $inventory): View|RedirectResponse
    {
        if ($inventory->isCompleted()) {
            return redirect()->back()->withErrors(['Неможливо редагувати завершену інвентаризацію']);
        }

        $inventory->load(['items.inventoryItem.branch']);

        return view('warehouse-inventory.edit', compact('inventory'));
    }

    /**
     * Save the counted quantity of one row (AJAX from the counting screen).
     */
    public function updateItem(UpdateWarehouseInventoryItemRequest $request, WarehouseInventory $inventory, string $item): JsonResponse
    {
        $inventoryItem = $inventory->items()->whereKey($item)->firstOrFail();
        $line = ['id' => $inventoryItem->id, 'actual_quantity' => $request->validated('actual_quantity')];

        if ($request->has('note')) {
            $line['note'] = $request->validated('note');
        }

        try {
            $updated = $this->stockTake->saveCounts($inventory, [$line])->first();
        } catch (\DomainException $exception) {
            return response()->json(['error' => $exception->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'difference' => $updated->difference,
            'message' => 'Позицію оновлено',
        ]);
    }

    /**
     * Save the counted quantities of many rows in one request (AJAX from the counting screen).
     */
    public function updateItems(SaveWarehouseInventoryCountsRequest $request, WarehouseInventory $inventory): JsonResponse
    {
        try {
            $updated = $this->stockTake->saveCounts($inventory, $request->lines());
        } catch (\DomainException $exception) {
            return response()->json(['error' => $exception->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'saved' => $updated->count(),
            'message' => "Збережено позицій: {$updated->count()}",
        ]);
    }

    public function complete(CompleteWarehouseInventoryRequest $request, WarehouseInventory $inventory): RedirectResponse
    {
        try {
            $summary = $this->stockTake->complete($inventory, $request->user(), $request->lines());
        } catch (\DomainException $exception) {
            return redirect()->back()->withErrors([$exception->getMessage()]);
        }

        $warnings = [];

        if ($summary['clamped'] !== []) {
            $warnings[] = 'Нестачу застосовано частково, бо залишок не може бути від\'ємним: '.$this->stockTake->names($summary['clamped']).'.';
        }

        if ($summary['unchanged'] !== []) {
            $warnings[] = 'Нестачу не застосовано, бо залишок уже нульовий: '.$this->stockTake->names($summary['unchanged']).'.';
        }

        if ($summary['missing'] > 0) {
            $warnings[] = "Пропущено позицій: {$summary['missing']} — запис обладнання видалено.";
        }

        $redirect = redirect()->route('warehouse-inventory.show', $inventory)
            ->with('success', "Інвентаризацію завершено. Скориговано залишків: {$summary['adjusted']}.");

        return $warnings === [] ? $redirect : $redirect->with('warning', implode(' ', $warnings));
    }

    /**
     * Cancel an unfinished stock-take; a completed one stays as the record of what was applied.
     */
    public function destroy(WarehouseInventory $inventory): RedirectResponse
    {
        try {
            $this->stockTake->cancel($inventory);
        } catch (\DomainException $exception) {
            return redirect()->back()->withErrors(['Завершену інвентаризацію не можна скасувати']);
        }

        return redirect()->route('warehouse-inventory.index')
            ->with('success', "Інвентаризацію {$inventory->inventory_number} скасовано. Залишки не змінювались.");
    }

    public function quickInventory(Request $request): View
    {
        $withArchived = $request->boolean('with_archived');

        $items = $this->stockTake->countableQuery($withArchived)
            ->with('branch')
            ->orderBy('branch_id')
            ->orderBy('equipment_type')
            ->get();

        return view('warehouse-inventory.quick', compact('items', 'withArchived'));
    }

    public function processQuickInventory(ProcessQuickWarehouseInventoryRequest $request): RedirectResponse
    {
        try {
            $result = $this->stockTake->quick($request->user(), $request->validated('notes'), $request->lines());
        } catch (\DomainException $exception) {
            return back()->withInput()->withErrors(['items' => $exception->getMessage()]);
        }

        $redirect = redirect()->route('warehouse-inventory.index')
            ->with('success', "Швидку інвентаризацію завершено. Скориговано залишків: {$result['adjusted']}.");

        if ($result['moved'] !== []) {
            $redirect->with('warning', 'Поки сторінка була відкрита, залишок змінився (розбіжність пораховано від актуального залишку): '.$this->stockTake->names($result['moved']).'.');
        }

        return $redirect;
    }
}
