<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBranchRequest;
use App\Http\Requests\UpdateBranchRequest;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BranchController extends Controller
{
    /**
     * List all branches with their counters; management controls are rendered for admins only.
     */
    public function index(): View
    {
        $branches = Branch::withCount(['repairRequests', 'cartridgeReplacements', 'inventory'])
            ->orderBy('name')
            ->get();

        return view('branches.index', [
            'branches' => $branches,
            'warehouseBranchId' => WarehouseController::WAREHOUSE_BRANCH_ID,
        ]);
    }

    /**
     * Show a single branch with its counters, rooms, equipment summary and latest repair requests.
     */
    public function show(Branch $branch): View
    {
        $branch->loadCount(['repairRequests', 'cartridgeReplacements', 'inventory', 'cabinets']);

        $recentRepairs = $branch->repairRequests()
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $rooms = $branch->inventory()
            ->toBase()
            ->selectRaw('room_number, COUNT(*) as items_count, SUM(quantity) as total_quantity')
            ->groupBy('room_number')
            ->orderBy('room_number')
            ->get();

        $equipmentTypes = $branch->inventory()
            ->toBase()
            ->selectRaw('equipment_type, COUNT(*) as items_count, SUM(quantity) as total_quantity')
            ->groupBy('equipment_type')
            ->orderByDesc('items_count')
            ->orderBy('equipment_type')
            ->limit(12)
            ->get();

        return view('branches.show', compact('branch', 'recentRepairs', 'rooms', 'equipmentTypes'));
    }

    public function create(): View
    {
        return view('branches.create');
    }

    public function store(StoreBranchRequest $request): RedirectResponse
    {
        Branch::create([
            'name' => $request->validated('name'),
            'is_active' => true,
        ]);

        return redirect()->route('branches.index')->with('success', 'Філію створено');
    }

    public function edit(Branch $branch): View
    {
        return view('branches.edit', [
            'branch' => $branch,
            'isWarehouseBranch' => $branch->id === WarehouseController::WAREHOUSE_BRANCH_ID,
        ]);
    }

    public function update(UpdateBranchRequest $request, Branch $branch): RedirectResponse
    {
        $branch->update($request->validated());

        return redirect()->route('branches.index')->with('success', 'Філію оновлено');
    }
}
