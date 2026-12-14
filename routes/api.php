<?php

// routes/api.php

use App\Http\Controllers\Api\MonthlyStatsController;
use App\Http\Controllers\Api\TelegramBotController;
use App\Models\Branch;
use App\Models\CartridgeReplacement;
use App\Models\RepairRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Telegram Bot Integration Routes
Route::prefix('telegram')->name('telegram.')->group(function () {

    // Основной webhook для бота (без токена - публичный)
    Route::post('/webhook', [TelegramBotController::class, 'webhook'])->name('webhook');

    // Совместимость со старыми маршрутами
    Route::post('/repair-notification', function (Request $request) {
        Log::info('Repair notification received', $request->all());

        return response()->json(['status' => 'ok']);
    });
});

// Внутренние API маршруты для веб-панели
Route::middleware(['auth:sanctum'])->prefix('internal')->name('internal.')->group(function () {

    // Статистика для дашборда
    Route::get('/dashboard-stats', function () {
        return response()->json([
            'repairs' => [
                'total' => RepairRequest::count(),
                'new' => RepairRequest::where('status', 'нова')->count(),
                'in_progress' => RepairRequest::where('status', 'в_роботі')->count(),
                'completed' => RepairRequest::where('status', 'виконана')->count(),
            ],
            'cartridges' => [
                'total' => CartridgeReplacement::count(),
                'this_month' => CartridgeReplacement::whereMonth('created_at', now()->month)->count(),
            ],
            'branches' => Branch::where('is_active', true)->count(),
        ]);
    })->name('dashboard.stats');

    // Данные для графиков
    Route::get('/repairs/monthly', [MonthlyStatsController::class, 'repairs'])->name('repairs.monthly');
    Route::get('/cartridges/monthly', [MonthlyStatsController::class, 'cartridges'])->name('cartridges.monthly');

    // Статистика по филиалам
    Route::get('/branches/stats', function () {
        $branchStats = Branch::withCount([
            'repairRequests',
            'cartridgeReplacements',
        ])
            ->where('is_active', true)
            ->orderBy('repair_requests_count', 'desc')
            ->get();

        return response()->json($branchStats);
    })->name('branches.stats');
});

// Публичные API маршруты (для внешних интеграций)
Route::prefix('public')->name('public.')->group(function () {

    // Проверка статуса системы
    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'timestamp' => now(),
            'version' => config('app.version', '1.0.0'),
        ]);
    })->name('health');

    // Получение информации о филиалах (публично)
    Route::get('/branches', function () {
        $branches = Branch::where('is_active', true)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $branches,
        ]);
    })->name('branches');
});
