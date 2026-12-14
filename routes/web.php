<?php

// routes/web.php
use App\Http\Controllers\AdminNoteController;
use App\Http\Controllers\BranchAnalyticsController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CabinetController;
use App\Http\Controllers\CabinetShiftController;
use App\Http\Controllers\CartridgeReplacementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DirectorExportController;
use App\Http\Controllers\DirectorInventoryController;
use App\Http\Controllers\InventoryAuditController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryExportController;
use App\Http\Controllers\MedicalStaffController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\RepairMasterController;
use App\Http\Controllers\RepairOrderController;
use App\Http\Controllers\RepairRequestController;
use App\Http\Controllers\RepairTrackingController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarehouseInventoryController;
use App\Http\Controllers\WorkLogController;
use App\Http\Controllers\WriteoffRequestController;
use App\Models\RoomInventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
});

// Аутентификация (Laravel Breeze)
require __DIR__.'/auth.php';

// Защищенные маршруты
Route::middleware(['auth', 'verified'])->group(function () {

    // Главная страница - дашборд
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Профиль пользователя
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Заявки на ремонт
    Route::resource('repairs', RepairRequestController::class)->only(['index', 'show', 'update']);
    Route::post('/repairs/{repair}/issue-from-warehouse', [RepairRequestController::class, 'issueFromWarehouse'])->name('repairs.issue-from-warehouse');

    // Замены картриджей
    Route::resource('cartridges', CartridgeReplacementController::class)->only(['index', 'show']);
    Route::post('/cartridges/{cartridge}/issue-from-warehouse', [CartridgeReplacementController::class, 'issueFromWarehouse'])->name('cartridges.issue-from-warehouse');

    // Облік ремонтів (доступно всем авторизованным пользователям)
    Route::resource('repair-tracking', RepairTrackingController::class);

    // Отчеты
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportsController::class, 'index'])->name('index');
        Route::get('/repairs', [ReportsController::class, 'repairs'])->name('repairs');
        Route::get('/cartridges', [ReportsController::class, 'cartridges'])->name('cartridges');
        Route::get('/inventory', [ReportsController::class, 'inventory'])->name('inventory');
        Route::get('/export', [ReportsController::class, 'export'])->name('export');
    });

    // Только для администраторов
    Route::middleware('role:admin')->group(function () {
        // Користувачі системи та Telegram-профілі
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::patch('users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
        Route::patch('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::patch('telegram-profiles/{telegramProfile}/toggle-ban', [UserController::class, 'toggleTelegramBan'])->name('telegram-profiles.toggle-ban');

        // Нотатки адміністраторів (створення, редагування, видалення)
        Route::post('admin-notes', [AdminNoteController::class, 'store'])->name('admin-notes.store');
        Route::patch('admin-notes/{adminNote}', [AdminNoteController::class, 'update'])->name('admin-notes.update');
        Route::delete('admin-notes/{adminNote}', [AdminNoteController::class, 'destroy'])->name('admin-notes.destroy');

        // Журнал робіт: завершення запису "в процесі"
        Route::patch('work-logs/{workLog}/complete', [WorkLogController::class, 'complete'])->name('work-logs.complete');

        // Филиалы
        Route::resource('branches', BranchController::class)->only(['create', 'store', 'edit', 'update']);

        // Мастеры по ремонту
        Route::resource('repair-masters', RepairMasterController::class)->only(['index', 'store', 'update', 'destroy']);

        // Медперсонал (лікарі, медсестри)
        Route::resource('medical-staff', MedicalStaffController::class)->only(['index', 'update']);

        // Кабінети та зміни
        Route::resource('cabinets', CabinetController::class)->except(['show']);
        Route::patch('cabinet-shifts/{cabinetShift}', [CabinetShiftController::class, 'update'])->name('cabinet-shifts.update');

        // Експорт інвентарю (ПЕРЕД resource route!)
        Route::get('inventory-export', [InventoryController::class, 'export'])
            ->name('inventory.export');
        Route::get('inventory/export-form', [InventoryExportController::class, 'exportForm'])
            ->name('inventory.export.form');
        Route::get('inventory/export-printers', [InventoryExportController::class, 'exportPrinters'])
            ->name('inventory.export.printers');
        Route::get('inventory/export-branch', [InventoryExportController::class, 'exportByBranch'])
            ->name('inventory.export.branch');
        Route::get('inventory/export-room', [InventoryExportController::class, 'exportByRoom'])
            ->name('inventory.export.room');
        Route::get('inventory/export/totals', [InventoryExportController::class, 'exportGroupedTotals'])
            ->name('inventory.export.totals');
        Route::get('inventory/export/grouped-detailed', [InventoryExportController::class, 'exportGroupedDetailed'])
            ->name('inventory.export.grouped');

        // Масове додавання (ПЕРЕД resource route!)
        Route::post('inventory/bulk-store', [InventoryController::class, 'storeBulk'])
            ->name('inventory.store-bulk');

        // Валідація інвентарних номерів (AJAX)
        Route::post('inventory/validate-numbers', [InventoryController::class, 'validateInventoryNumbers'])
            ->name('inventory.validate-numbers');

        // Переміщення товарів (ПЕРЕД resource route!)
        Route::get('inventory/{inventory}/transfer', [InventoryController::class, 'transferForm'])
            ->name('inventory.transfer-form');
        Route::post('inventory/{inventory}/transfer', [InventoryController::class, 'transfer'])
            ->name('inventory.transfer');

        // Основні маршрути інвентарю (resource route ОСТАННІМ!)
        Route::resource('inventory', InventoryController::class);

    });

    // Журнал робіт (для admin та director)
    Route::middleware('role:admin,director')->group(function () {
        Route::resource('work-logs', WorkLogController::class);

        // Нотатки адміністраторів (директор бачить лише спільні)
        Route::get('admin-notes', [AdminNoteController::class, 'index'])->name('admin-notes.index');
    });

    // API маршруты для AJAX запросов
    Route::prefix('api')->name('api.')->group(function () {
        Route::get('/stats/monthly', [DashboardController::class, 'monthlyStats'])->name('stats.monthly');
        Route::get('/repairs/chart-data', [RepairRequestController::class, 'chartData'])->name('repairs.chart');
    });

    // === МАРШРУТЫ ЭКСПОРТА ДЛЯ ДИРЕКТОРА ===
    Route::middleware('role:director')->group(function () {
        Route::get('/director/export/pdf', [DirectorExportController::class, 'exportDashboardPdf'])->name('director.export.pdf');
        Route::get('/director/export/excel', [DirectorExportController::class, 'exportDashboardExcel'])->name('director.export.excel');

        // Аналітика філій
        Route::prefix('branch-analytics')->name('branch-analytics.')->group(function () {
            Route::get('/', [BranchAnalyticsController::class, 'index'])->name('index');
            Route::get('/{branch}', [BranchAnalyticsController::class, 'show'])->name('show');
            Route::get('/{branch}/export/{format}', [BranchAnalyticsController::class, 'export'])->name('export')->where('format', 'pdf|excel');
        });

        // Інвентар та прогнозування
        Route::prefix('director-inventory')->name('director-inventory.')->group(function () {
            Route::get('/warehouse', [DirectorInventoryController::class, 'warehouse'])->name('warehouse');
            Route::get('/equipment', [DirectorInventoryController::class, 'equipment'])->name('equipment');
            Route::get('/forecasting', [DirectorInventoryController::class, 'forecasting'])->name('forecasting');
        });
    });

    // === МАРШРУТЫ ДЛЯ ОДОБРЕНИЯ ЗАЯВОК НА РЕМОНТ (только director и admin) ===
    Route::middleware('role:admin,director')->group(function () {
        Route::post('/repair-orders/{repairOrder}/approve', [RepairOrderController::class, 'approve'])->name('repair-orders.approve');
        Route::post('/repair-orders/{repairOrder}/reject', [RepairOrderController::class, 'reject'])->name('repair-orders.reject');

        // Заявки на закупку - подтверждение, отклонение, архивирование
        Route::post('/purchase-requests/{purchaseRequest}/approve', [PurchaseRequestController::class, 'approve'])->name('purchase-requests.approve');
        Route::post('/purchase-requests/{purchaseRequest}/reject', [PurchaseRequestController::class, 'reject'])->name('purchase-requests.reject');
        Route::post('/purchase-requests/{purchaseRequest}/archive', [PurchaseRequestController::class, 'archive'])->name('purchase-requests.archive');
    });

    // === МАРШРУТЫ СКЛАДА ДЛЯ АДМИН И WAREHOUSE_KEEPER ===
    Route::middleware('role:admin,warehouse_keeper')->group(function () {

        // Склад - товары
        Route::get('/warehouse', [WarehouseController::class, 'index'])->name('warehouse.index');
        Route::get('/warehouse/create', [WarehouseController::class, 'create'])->name('warehouse.create');
        Route::post('/warehouse', [WarehouseController::class, 'store'])->name('warehouse.store');

        // Операції по найменуванню (ПЕРЕД динамічними маршрутами!)
        Route::get('/warehouse/by-name', [WarehouseController::class, 'showByName'])->name('warehouse.show-by-name');
        Route::post('/warehouse/issue-by-name', [WarehouseController::class, 'issueByName'])->name('warehouse.issue-by-name');
        Route::post('/warehouse/receipt-by-name', [WarehouseController::class, 'receiptByName'])->name('warehouse.receipt-by-name');
        Route::post('/warehouse/toggle-priority', [WarehouseController::class, 'togglePriority'])->name('warehouse.toggle-priority');
        Route::post('/warehouse/archive-by-name', [WarehouseController::class, 'archiveByName'])->name('warehouse.archive-by-name');
        Route::post('/warehouse/restore-by-name', [WarehouseController::class, 'restoreByName'])->name('warehouse.restore-by-name');
        Route::post('/warehouse/issue-batch', [WarehouseController::class, 'issueBatch'])->name('warehouse.issue-batch');
        Route::get('/warehouse/room-equipment', [WarehouseController::class, 'roomEquipment'])->name('warehouse.room-equipment');

        // Динамічні маршрути (ПІСЛЯ статичних!)
        Route::get('/warehouse/{item}', [WarehouseController::class, 'show'])->name('warehouse.show');
        Route::get('/warehouse/{item}/edit', [WarehouseController::class, 'edit'])->name('warehouse.edit');
        Route::patch('/warehouse/{item}', [WarehouseController::class, 'update'])->name('warehouse.update');

        // Операции с конкретними товарами
        Route::post('/warehouse/{item}/receipt', [WarehouseController::class, 'receipt'])->name('warehouse.receipt');
        Route::post('/warehouse/{item}/issue', [WarehouseController::class, 'issue'])->name('warehouse.issue');

        // Движения товаров
        Route::get('/warehouse-movements', [WarehouseController::class, 'movements'])->name('warehouse.movements');

        // Инвентаризация склада
        Route::prefix('warehouse-inventory')->name('warehouse-inventory.')->group(function () {
            // Основні маршрути
            Route::get('/', [WarehouseInventoryController::class, 'index'])->name('index');
            Route::get('/create', [WarehouseInventoryController::class, 'create'])->name('create');
            Route::post('/', [WarehouseInventoryController::class, 'store'])->name('store');

            // ВАЖЛИВО: Швидка інвентаризація ПЕРЕД динамічними маршрутами
            Route::get('quick/start', [WarehouseInventoryController::class, 'quickInventory'])->name('quick');
            Route::post('quick/process', [WarehouseInventoryController::class, 'processQuickInventory'])->name('process-quick');

            // Динамічні маршруты (після quick)
            Route::get('{inventory}', [WarehouseInventoryController::class, 'show'])->name('show');
            Route::get('{inventory}/edit', [WarehouseInventoryController::class, 'edit'])->name('edit');
            Route::delete('{inventory}', [WarehouseInventoryController::class, 'destroy'])->name('destroy');

            // Додаткові дії
            Route::patch('{inventory}/complete', [WarehouseInventoryController::class, 'complete'])->name('complete');
            Route::patch('{inventory}/items', [WarehouseInventoryController::class, 'updateItems'])->name('update-items');
            Route::patch('{inventory}/items/{item}', [WarehouseInventoryController::class, 'updateItem'])->name('update-item');
        });

        // Обхід кабінетів: чернетка інвентаризації → звірка → застосування
        Route::prefix('inventory-audits')->name('inventory-audits.')->group(function () {
            Route::get('/', [InventoryAuditController::class, 'index'])->name('index');
            Route::post('/', [InventoryAuditController::class, 'store'])->name('store');
            Route::get('{inventoryAudit}', [InventoryAuditController::class, 'show'])->name('show');
            Route::delete('{inventoryAudit}', [InventoryAuditController::class, 'destroy'])->name('destroy');
            Route::get('{inventoryAudit}/room-data', [InventoryAuditController::class, 'roomData'])->name('room-data');
            Route::post('{inventoryAudit}/rooms', [InventoryAuditController::class, 'saveRoom'])->name('rooms.save');
            Route::delete('{inventoryAudit}/rooms/{room}', [InventoryAuditController::class, 'destroyRoom'])->name('rooms.destroy');
            Route::get('{inventoryAudit}/review', [InventoryAuditController::class, 'review'])->name('review');
            Route::post('{inventoryAudit}/apply', [InventoryAuditController::class, 'apply'])->name('apply');
        });

        // Заявки на закупку
        Route::resource('purchase-requests', PurchaseRequestController::class)->names([
            'index' => 'purchase-requests.index',
            'create' => 'purchase-requests.create',
            'store' => 'purchase-requests.store',
            'show' => 'purchase-requests.show',
            'edit' => 'purchase-requests.edit',
            'update' => 'purchase-requests.update',
        ]);

        // Налаштування документів заявок
        Route::post('/purchase-requests/print-settings', [PurchaseRequestController::class, 'updatePrintSettings'])->name('purchase-requests.print-settings');

        // Дополнительные действия с заявками
        Route::post('/purchase-requests/{purchaseRequest}/submit', [PurchaseRequestController::class, 'submit'])->name('purchase-requests.submit');
        Route::post('/purchase-requests/{purchaseRequest}/split', [PurchaseRequestController::class, 'split'])->name('purchase-requests.split');
        Route::post('/purchase-requests/{purchaseRequest}/receive', [PurchaseRequestController::class, 'receive'])->name('purchase-requests.receive');
        Route::get('/purchase-requests/{purchaseRequest}/print', [PurchaseRequestController::class, 'print'])->name('purchase-requests.print');

        // Архив заявок на закупку
        Route::get('/purchase-requests-archive', [PurchaseRequestController::class, 'archiveIndex'])->name('purchase-requests.archiveIndex');
        Route::post('/purchase-requests/{purchaseRequest}/restore', [PurchaseRequestController::class, 'restore'])->name('purchase-requests.restore');

        // Заявки на списання
        Route::resource('writeoff-requests', WriteoffRequestController::class);
        Route::post('/writeoff-requests/{writeoffRequest}/submit', [WriteoffRequestController::class, 'submit'])->name('writeoff-requests.submit');
        Route::post('/writeoff-requests/{writeoffRequest}/approve', [WriteoffRequestController::class, 'approve'])->name('writeoff-requests.approve');
        Route::post('/writeoff-requests/{writeoffRequest}/reject', [WriteoffRequestController::class, 'reject'])->name('writeoff-requests.reject');
        Route::post('/writeoff-requests/{writeoffRequest}/complete', [WriteoffRequestController::class, 'complete'])->name('writeoff-requests.complete');
        Route::post('/writeoff-requests/{writeoffRequest}/archive', [WriteoffRequestController::class, 'archive'])->name('writeoff-requests.archive');
        Route::get('/writeoff-requests/{writeoffRequest}/print', [WriteoffRequestController::class, 'print'])->name('writeoff-requests.print');
        Route::get('/writeoff-requests/{writeoffRequest}/movements', [WriteoffRequestController::class, 'movements'])->name('writeoff-requests.movements');

        // Заявки на ремонт (новая система)
        Route::resource('repair-orders', RepairOrderController::class)->names([
            'index' => 'repair-orders.index',
            'create' => 'repair-orders.create',
            'store' => 'repair-orders.store',
            'show' => 'repair-orders.show',
            'edit' => 'repair-orders.edit',
            'update' => 'repair-orders.update',
            'destroy' => 'repair-orders.destroy',
        ]);

        // Дополнительные действия с заявками на ремонт
        Route::post('/repair-orders/{repairOrder}/submit', [RepairOrderController::class, 'submit'])->name('repair-orders.submit');
        Route::post('/repair-orders/{repairOrder}/receive-items', [RepairOrderController::class, 'receiveItems'])->name('repair-orders.receive-items');

        // API для автозаполнения
        Route::get('/api/warehouse-items/search', function (Request $request) {
            $query = $request->get('q', '');

            // ЗМІНЕНО: шукаємо в room_inventory замість warehouse_items
            $items = RoomInventory::where('branch_id', 6) // Тільки склад
                ->notArchived()
                ->where(function ($q) use ($query) {
                    $q->where('equipment_type', 'like', "%{$query}%") // назва товару
                        ->orWhere('inventory_number', 'like', "%{$query}%") // код товару
                        ->orWhere('full_name', 'like', "%{$query}%"); // повна назва товару
                })
                ->limit(10)
                ->get(['id', 'equipment_type as name', 'inventory_number as code', 'unit', 'price', 'full_name']);

            return response()->json($items);
        })->name('api.warehouse-items.search');

        Route::post('/api/warehouse-items/search-batch', function (Request $request) {
            $queries = $request->get('queries', []);

            if (empty($queries)) {
                return response()->json([]);
            }

            $results = [];
            foreach ($queries as $itemName) {
                $items = RoomInventory::where('branch_id', 6) // Тільки склад
                    ->notArchived()
                    ->where(function ($q) use ($itemName) {
                        $q->where('equipment_type', 'like', "%{$itemName}%") // назва товару
                            ->orWhere('inventory_number', 'like', "%{$itemName}%") // код товару
                            ->orWhere('full_name', 'like', "%{$itemName}%"); // повна назва товару
                    })
                    ->limit(1)
                    ->get(['id', 'equipment_type as name', 'inventory_number as code', 'unit', 'price', 'full_name'])
                    ->first();

                $results[$itemName] = $items ? [$items->toArray()] : [];
            }

            return response()->json($results);
        })->name('api.warehouse-items.search-batch');
    });

    // === МАРШРУТЫ ДЛЯ ВСЕХ (включая складовщика) ===
    Route::middleware('role:admin,warehouse_keeper,warehouse_manager,director')->group(function () {

        // Филиалы (просмотр для всех)
        Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
        Route::get('/branches/{branch}', [BranchController::class, 'show'])->name('branches.show');

        // Инвентарь (просмотр для всех)
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/inventory/{inventory}', [InventoryController::class, 'show'])->name('inventory.show');
    });
});

// Middleware для регистрации
Route::middleware('guest')->group(function () {
    // Дополнительные маршруты для гостей при необходимости
});
