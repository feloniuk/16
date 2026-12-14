<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CartridgeReplacement;
use App\Models\RepairRequest;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * Monthly counts for the dashboard charts of the internal API.
 *
 * Months are grouped in PHP with Carbon instead of YEAR()/MONTH() so the same code runs on MySQL, MariaDB and SQLite.
 */
class MonthlyStatsController extends Controller
{
    private const MONTHS_BACK = 6;

    public function repairs(): JsonResponse
    {
        return response()->json($this->countByMonth(RepairRequest::query()));
    }

    public function cartridges(): JsonResponse
    {
        return response()->json($this->countByMonth(CartridgeReplacement::query()));
    }

    /**
     * Counts the records created in the last six months, oldest month first; months without records are left out.
     *
     * @return array<int, array{year: int, month: int, count: int}>
     */
    private function countByMonth(Builder $query): array
    {
        return $query
            ->where('created_at', '>=', now()->subMonths(self::MONTHS_BACK))
            ->orderBy('created_at')
            ->pluck('created_at')
            ->countBy(fn (CarbonInterface $createdAt): string => $createdAt->format('Y-m'))
            ->map(fn (int $count, string $yearMonth): array => [
                'year' => (int) substr($yearMonth, 0, 4),
                'month' => (int) substr($yearMonth, 5, 2),
                'count' => $count,
            ])
            ->values()
            ->all();
    }
}
