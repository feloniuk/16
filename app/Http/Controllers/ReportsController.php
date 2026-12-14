<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Models\Branch;
use App\Models\CartridgeReplacement;
use App\Models\RepairRequest;
use App\Models\RoomInventory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    private const NO_BRANCH_LABEL = 'Без філії';

    private const RECENT_LIMIT = 50;

    public function index(): View
    {
        return view('reports.index');
    }

    /**
     * Repair requests for a period: totals by status, by branch and by day.
     */
    public function repairs(ReportFilterRequest $request): View
    {
        $repairs = $this->repairsQuery($request)->get();

        $stats = [
            'total' => $repairs->count(),
            'new' => $repairs->where('status', 'нова')->count(),
            'in_progress' => $repairs->where('status', 'в_роботі')->count(),
            'completed' => $repairs->where('status', 'виконана')->count(),
        ];

        $dailyStats = $repairs
            ->groupBy(fn (RepairRequest $repair): string => $repair->created_at->format('Y-m-d'))
            ->map(fn (Collection $group): int => $group->count())
            ->sortKeysDesc();

        $branchStats = $repairs
            ->groupBy(fn (RepairRequest $repair): string => $repair->branch?->name ?? self::NO_BRANCH_LABEL)
            ->map(fn (Collection $group): array => [
                'total' => $group->count(),
                'new' => $group->where('status', 'нова')->count(),
                'in_progress' => $group->where('status', 'в_роботі')->count(),
                'completed' => $group->where('status', 'виконана')->count(),
            ])
            ->sortByDesc('total');

        return view('reports.repairs', [
            'recentRepairs' => $repairs->take(self::RECENT_LIMIT),
            'stats' => $stats,
            'dailyStats' => $dailyStats,
            'branchStats' => $branchStats,
            'branches' => $this->activeBranches(),
            'dateFrom' => $request->dateFrom(),
            'dateTo' => $request->dateTo(),
            'branchId' => $request->branchId(),
        ]);
    }

    /**
     * Cartridge replacements for a period: totals by cartridge type, by branch and by day.
     */
    public function cartridges(ReportFilterRequest $request): View
    {
        $cartridges = $this->cartridgesQuery($request)->get();

        $typeStats = $cartridges
            ->groupBy(fn (CartridgeReplacement $cartridge): string => $cartridge->cartridge_type ?: 'Не вказано')
            ->map(fn (Collection $group): int => $group->count())
            ->sortDesc();

        $branchStats = $cartridges
            ->groupBy(fn (CartridgeReplacement $cartridge): string => $cartridge->branch?->name ?? self::NO_BRANCH_LABEL)
            ->map(fn (Collection $group): int => $group->count())
            ->sortDesc();

        $dailyStats = $cartridges
            ->groupBy(fn (CartridgeReplacement $cartridge): string => $cartridge->replacement_date->format('Y-m-d'))
            ->map(fn (Collection $group): int => $group->count())
            ->sortKeysDesc();

        return view('reports.cartridges', [
            'recentCartridges' => $cartridges->take(self::RECENT_LIMIT),
            'total' => $cartridges->count(),
            'typeStats' => $typeStats,
            'branchStats' => $branchStats,
            'dailyStats' => $dailyStats,
            'branches' => $this->activeBranches(),
            'dateFrom' => $request->dateFrom(),
            'dateTo' => $request->dateTo(),
            'branchId' => $request->branchId(),
        ]);
    }

    /**
     * Equipment in branches (warehouse stock excluded): totals by type, by branch and by brand.
     */
    public function inventory(): View
    {
        $typeStats = RoomInventory::query()
            ->equipment()
            ->toBase()
            ->selectRaw('equipment_type, COUNT(*) as items_count')
            ->groupBy('equipment_type')
            ->orderByDesc('items_count')
            ->orderBy('equipment_type')
            ->pluck('items_count', 'equipment_type');

        $branchNames = Branch::query()->pluck('name', 'id');

        $branchStats = RoomInventory::query()
            ->equipment()
            ->toBase()
            ->selectRaw('branch_id, COUNT(*) as items_count, COUNT(DISTINCT equipment_type) as types_count')
            ->groupBy('branch_id')
            ->orderByDesc('items_count')
            ->get()
            ->map(fn (object $row): array => [
                'branch_id' => $branchNames->has($row->branch_id) ? (int) $row->branch_id : null,
                'name' => $branchNames->get($row->branch_id, self::NO_BRANCH_LABEL),
                'total' => (int) $row->items_count,
                'types' => (int) $row->types_count,
            ]);

        $brandStats = RoomInventory::query()
            ->equipment()
            ->whereNotNull('brand')
            ->where('brand', '!=', '')
            ->toBase()
            ->selectRaw('brand, COUNT(*) as items_count')
            ->groupBy('brand')
            ->orderByDesc('items_count')
            ->orderBy('brand')
            ->limit(10)
            ->pluck('items_count', 'brand');

        return view('reports.inventory', [
            'total' => (int) $typeStats->sum(),
            'typeStats' => $typeStats,
            'branchStats' => $branchStats,
            'brandStats' => $brandStats,
        ]);
    }

    /**
     * Download the data of one report as CSV (semicolon separated, UTF-8 with BOM for Excel).
     */
    public function export(ReportFilterRequest $request): StreamedResponse
    {
        return match ($request->query('type', 'repairs')) {
            'repairs' => $this->exportRepairs($request),
            'cartridges' => $this->exportCartridges($request),
            'inventory' => $this->exportInventory(),
            default => abort(404),
        };
    }

    private function exportRepairs(ReportFilterRequest $request): StreamedResponse
    {
        $rows = $this->repairsQuery($request)->lazy()->map(fn (RepairRequest $repair): array => [
            $repair->id,
            $repair->branch?->name ?? self::NO_BRANCH_LABEL,
            $repair->room_number,
            $repair->description,
            $repair->username ?: 'ID: '.$repair->user_telegram_id,
            $repair->phone,
            $repair->status,
            $repair->created_at?->format('d.m.Y H:i'),
            $repair->updated_at?->format('d.m.Y H:i'),
        ]);

        return $this->streamCsv(
            'repairs_report',
            ['ID', 'Філія', 'Кабінет', 'Опис', 'Користувач', 'Телефон', 'Статус', 'Створено', 'Оновлено'],
            $rows
        );
    }

    private function exportCartridges(ReportFilterRequest $request): StreamedResponse
    {
        $rows = $this->cartridgesQuery($request)->lazy()->map(fn (CartridgeReplacement $cartridge): array => [
            $cartridge->id,
            $cartridge->branch?->name ?? self::NO_BRANCH_LABEL,
            $cartridge->room_number,
            $cartridge->printer_info,
            $cartridge->cartridge_type,
            $cartridge->username ?: 'ID: '.$cartridge->user_telegram_id,
            $cartridge->replacement_date?->format('d.m.Y'),
            $cartridge->notes,
        ]);

        return $this->streamCsv(
            'cartridges_report',
            ['ID', 'Філія', 'Кабінет', 'Принтер', 'Тип картриджа', 'Користувач', 'Дата заміни', 'Примітки'],
            $rows
        );
    }

    private function exportInventory(): StreamedResponse
    {
        $rows = RoomInventory::query()
            ->equipment()
            ->with('branch')
            ->orderBy('branch_id')
            ->orderBy('room_number')
            ->orderBy('id')
            ->lazy()
            ->map(fn (RoomInventory $item): array => [
                $item->id,
                $item->branch?->name ?? self::NO_BRANCH_LABEL,
                $item->room_number,
                $item->equipment_type,
                $item->brand,
                $item->model,
                $item->serial_number,
                $item->inventory_number,
                $item->notes,
            ]);

        return $this->streamCsv(
            'inventory_report',
            ['ID', 'Філія', 'Кабінет', 'Тип обладнання', 'Бренд', 'Модель', 'Серійний номер', 'Інвентарний номер', 'Примітки'],
            $rows
        );
    }

    /**
     * @return Builder<RepairRequest>
     */
    private function repairsQuery(ReportFilterRequest $request): Builder
    {
        return RepairRequest::query()
            ->with('branch')
            ->whereBetween('created_at', [$request->dateFrom(), $request->dateTo()])
            ->when($request->branchId(), fn (Builder $query, int $branchId) => $query->where('branch_id', $branchId))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * @return Builder<CartridgeReplacement>
     */
    private function cartridgesQuery(ReportFilterRequest $request): Builder
    {
        return CartridgeReplacement::query()
            ->with('branch')
            ->whereDate('replacement_date', '>=', $request->dateFrom()->toDateString())
            ->whereDate('replacement_date', '<=', $request->dateTo()->toDateString())
            ->when($request->branchId(), fn (Builder $query, int $branchId) => $query->where('branch_id', $branchId))
            ->orderByDesc('replacement_date')
            ->orderByDesc('id');
    }

    /**
     * @return Collection<int, Branch>
     */
    private function activeBranches(): Collection
    {
        return Branch::query()->where('is_active', true)->orderBy('name')->get();
    }

    /**
     * @param  array<int, string>  $header
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    private function streamCsv(string $name, array $header, iterable $rows): StreamedResponse
    {
        $filename = $name.'_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($header, $rows): void {
            $file = fopen('php://output', 'w');

            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, $header, ';');

            foreach ($rows as $row) {
                fputcsv($file, $row, ';');
            }

            fclose($file);
        }, $filename, ['Content-Type' => 'text/csv; charset=utf-8']);
    }
}
