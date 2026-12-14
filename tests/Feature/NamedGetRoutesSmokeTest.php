<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Cabinet;
use App\Models\CartridgeReplacement;
use App\Models\InventoryAudit;
use App\Models\PurchaseRequest;
use App\Models\RepairMaster;
use App\Models\RepairOrder;
use App\Models\RepairRequest;
use App\Models\RepairTracking;
use App\Models\RoomInventory;
use App\Models\User;
use App\Models\WarehouseInventory;
use App\Models\WorkLog;
use App\Models\WriteoffRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Regression net: every named GET page must answer without a server error. It catches routes whose
 * controller method or Blade view is missing, which is how /branches/create and /reports used to crash.
 *
 * A new page that fails here must be fixed, not added to the lists below: SKIPPED is only for pages that
 * cannot run in the test environment, KNOWN_BROKEN is a to-do list of crashes that existed before this test.
 */
class NamedGetRoutesSmokeTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    private const EXITS = 'writes the spreadsheet to php://output and calls exit, which would end the PHPUnit process';

    private const MYSQL_ONLY = 'uses MySQL-only SQL that the in-memory SQLite test database cannot run: ';

    /**
     * Pages that cannot be requested in the test environment, with the reason.
     * A key is a route name, or "route name@role" when only one role reaches the failing code.
     *
     * @var array<string, string>
     */
    private const SKIPPED = [
        'inventory.export' => self::EXITS,
        'inventory.export.printers' => self::EXITS,
        'inventory.export.branch' => self::EXITS,
        'inventory.export.room' => self::EXITS,
        'inventory.export.totals' => self::EXITS,
        'inventory.export.grouped' => self::EXITS,
        'director.export.excel' => self::EXITS,
        'dashboard@director' => self::MYSQL_ONLY.'YEAR() / MONTH()',
        'director-inventory.forecasting' => self::MYSQL_ONLY.'DATE_FORMAT()',
        'director.export.pdf' => 'barryvdh/laravel-dompdf is listed in composer.json but is not installed in this checkout',
    ];

    /**
     * Pages that really answer HTTP 500 and are still to be fixed, with the error.
     *
     * @var array<string, string>
     */
    private const KNOWN_BROKEN = [];

    /**
     * Routes with one parameter that is not a record of this application.
     *
     * @var array<int, string>
     */
    private const NOT_MODEL_ROUTES = ['password.reset', 'storage.local'];

    /**
     * Roles every route is requested with: a page closed for a role answers 403, which is not a crash.
     *
     * @var array<int, string>
     */
    private const ROLES = ['admin', 'director', 'warehouse_keeper'];

    protected function setUp(): void
    {
        parent::setUp();

        Branch::factory()->create(['name' => 'Поліклініка']);
        Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID, 'name' => 'Склад']);
    }

    private function makeUser(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    /**
     * @return array<int, RoutingRoute>
     */
    private function namedGetRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true)
                && $route->getName() !== null
                && ! array_key_exists($route->getName(), self::SKIPPED)
                && ! array_key_exists($route->getName(), self::KNOWN_BROKEN))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeInventoryRecord(int $branchId, array $attributes = []): RoomInventory
    {
        return RoomInventory::create(array_merge([
            'admin_telegram_id' => 0,
            'branch_id' => $branchId,
            'room_number' => '101',
            'equipment_type' => 'Принтер',
            'inventory_number' => 'INV-'.uniqid(),
            'quantity' => 10,
            'min_quantity' => 1,
            'unit' => 'шт',
        ], $attributes));
    }

    /**
     * Builds one record for a route parameter, or null when the sweep does not know that parameter.
     */
    private function makeRouteModel(string $routeName, string $parameter): ?object
    {
        $branch = Branch::query()->where('id', '!=', self::WAREHOUSE_BRANCH_ID)->firstOrFail();
        $owner = fn (): User => $this->makeUser('admin');

        return match (true) {
            $parameter === 'branch' => $branch,
            $parameter === 'cabinet' => Cabinet::factory()->create(['branch_id' => $branch->id]),
            $parameter === 'user' => $this->makeUser('director'),
            $parameter === 'work_log' => WorkLog::factory()->create(),
            $parameter === 'inventoryAudit' => InventoryAudit::factory()->create(),
            $parameter === 'purchaseRequest' || $parameter === 'purchase_request' => PurchaseRequest::factory()->create(),
            $parameter === 'writeoffRequest' || $parameter === 'writeoff_request' => WriteoffRequest::create([
                'user_id' => $owner()->id,
                'status' => 'draft',
                'description' => 'Списання старої техніки',
                'writeoff_date' => '2026-12-01',
            ]),
            $parameter === 'repair_order' => RepairOrder::create([
                'order_number' => 'RO-'.uniqid(),
                'user_id' => $owner()->id,
                'status' => 'draft',
                'description' => 'Ремонт принтера',
            ]),
            $parameter === 'repair_tracking' => RepairTracking::create([
                'equipment_id' => $this->makeInventoryRecord($branch->id)->id,
                'repair_master_id' => RepairMaster::create(['name' => 'Майстер', 'is_active' => true])->id,
                'sent_date' => '2026-12-01',
                'our_description' => 'Не вмикається',
                'status' => 'sent',
            ]),
            $parameter === 'repair' => RepairRequest::create([
                'user_telegram_id' => 12345,
                'branch_id' => $branch->id,
                'room_number' => '101',
                'description' => 'Не друкує принтер',
                'status' => 'нова',
            ]),
            $parameter === 'cartridge' => CartridgeReplacement::create([
                'user_telegram_id' => 12345,
                'branch_id' => $branch->id,
                'room_number' => '101',
                'printer_info' => 'HP LaserJet',
                'cartridge_type' => 'HP 85A',
                'replacement_date' => '2026-12-01',
            ]),
            $parameter === 'inventory' && str_starts_with($routeName, 'warehouse-inventory.') => WarehouseInventory::create([
                'user_id' => $owner()->id,
                'status' => 'in_progress',
            ]),
            $parameter === 'inventory' => $this->makeInventoryRecord($branch->id),
            $parameter === 'item' => $this->makeInventoryRecord(self::WAREHOUSE_BRANCH_ID, ['room_number' => 'Склад', 'equipment_type' => 'Ручки']),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<int, string>
     */
    private function serverErrorsFor(RoutingRoute $route, array $parameters = []): array
    {
        $failures = [];

        foreach (self::ROLES as $role) {
            if (array_key_exists($route->getName().'@'.$role, self::SKIPPED)) {
                continue;
            }

            ob_start();
            $response = $this->actingAs($this->makeUser($role))->get(route($route->getName(), $parameters));
            ob_end_clean();

            if ($response->getStatusCode() >= 500) {
                $failures[] = sprintf(
                    '%s (/%s) as %s: HTTP %d %s',
                    $route->getName(),
                    $route->uri(),
                    $role,
                    $response->getStatusCode(),
                    $response->exception?->getMessage() ?? ''
                );
            }
        }

        return $failures;
    }

    public function test_named_get_routes_without_parameters_do_not_crash(): void
    {
        $failures = [];
        $checked = 0;

        foreach ($this->namedGetRoutes() as $route) {
            if ($route->parameterNames() !== []) {
                continue;
            }

            $checked++;
            array_push($failures, ...$this->serverErrorsFor($route));
        }

        $this->assertGreaterThan(50, $checked);
        $this->assertSame([], $failures, "Pages answering with a server error:\n".implode("\n", $failures));
    }

    public function test_named_get_routes_with_one_model_parameter_do_not_crash(): void
    {
        $failures = [];
        $unknown = [];
        $checked = 0;

        foreach ($this->namedGetRoutes() as $route) {
            $parameterNames = $route->parameterNames();

            if (count($parameterNames) !== 1 || in_array($route->getName(), self::NOT_MODEL_ROUTES, true)) {
                continue;
            }

            $model = $this->makeRouteModel($route->getName(), $parameterNames[0]);

            if ($model === null) {
                $unknown[] = $route->getName();

                continue;
            }

            $checked++;
            array_push($failures, ...$this->serverErrorsFor($route, [$parameterNames[0] => $model]));
        }

        $this->assertSame([], $unknown, 'Teach makeRouteModel() to build a record for: '.implode(', ', $unknown));
        $this->assertGreaterThan(25, $checked);
        $this->assertSame([], $failures, "Pages answering with a server error:\n".implode("\n", $failures));
    }

    public function test_reports_are_closed_for_warehouse_keeper(): void
    {
        $keeper = $this->makeUser('warehouse_keeper');
        $reportRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true)
                && str_starts_with((string) $route->getName(), 'reports.'))
            ->map(fn (RoutingRoute $route): string => $route->getName())
            ->values();

        $this->assertNotEmpty($reportRoutes);

        foreach ($reportRoutes as $routeName) {
            $this->actingAs($keeper)->get(route($routeName))->assertForbidden();
        }
    }

    public function test_skip_lists_name_only_existing_routes(): void
    {
        $listed = array_merge(array_keys(self::SKIPPED), array_keys(self::KNOWN_BROKEN), self::NOT_MODEL_ROUTES);

        foreach ($listed as $entry) {
            $routeName = explode('@', $entry)[0];

            $this->assertTrue(Route::has($routeName), "Route [{$routeName}] no longer exists, remove it from the skip lists");
        }
    }
}
