# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to enhance the user's satisfaction building Laravel applications.

## Foundational Context
This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.2.27
- laravel/framework (LARAVEL) - v12
- laravel/prompts (PROMPTS) - v0
- laravel/sanctum (SANCTUM) - v4
- laravel/breeze (BREEZE) - v2
- laravel/mcp (MCP) - v0
- laravel/pint (PINT) - v1
- laravel/sail (SAIL) - v1
- phpunit/phpunit (PHPUNIT) - v11
- alpinejs (ALPINEJS) - v3
- tailwindcss (TAILWINDCSS) - v3

## Conventions
- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts
- Do not create verification scripts or tinker when tests cover that functionality and prove it works. Unit and feature tests are more important.

## Application Structure & Architecture
- Stick to existing directory structure - don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling
- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Replies
- Be concise in your explanations - focus on what's important rather than explaining obvious details.

## Documentation Files
- You must only create documentation files if explicitly requested by the user.


=== boost rules ===

## Laravel Boost
- Laravel Boost is an MCP server that comes with powerful tools designed specifically for this application. Use them.

## Artisan
- Use the `list-artisan-commands` tool when you need to call an Artisan command to double check the available parameters.

## URLs
- Whenever you share a project URL with the user you should use the `get-absolute-url` tool to ensure you're using the correct scheme, domain / IP, and port.

## Tinker / Debugging
- You should use the `tinker` tool when you need to execute PHP to debug code or query Eloquent models directly.
- Use the `database-query` tool when you only need to read from the database.

## Reading Browser Logs With the `browser-logs` Tool
- You can read browser logs, errors, and exceptions using the `browser-logs` tool from Boost.
- Only recent browser logs will be useful - ignore old logs.

## Searching Documentation (Critically Important)
- Boost comes with a powerful `search-docs` tool you should use before any other approaches. This tool automatically passes a list of installed packages and their versions to the remote Boost API, so it returns only version-specific documentation specific for the user's circumstance. You should pass an array of packages to filter on if you know you need docs for particular packages.
- The 'search-docs' tool is perfect for all Laravel related packages, including Laravel, Inertia, Livewire, Filament, Tailwind, Pest, Nova, Nightwatch, etc.
- You must use this tool to search for Laravel-ecosystem documentation before falling back to other approaches.
- Search the documentation before making code changes to ensure we are taking the correct approach.
- Use multiple, broad, simple, topic based queries to start. For example: `['rate limiting', 'routing rate limiting', 'routing']`.
- Do not add package names to queries - package information is already shared. For example, use `test resource table`, not `filament 4 test resource table`.

### Available Search Syntax
- You can and should pass multiple queries at once. The most relevant results will be returned first.

1. Simple Word Searches with auto-stemming - query=authentication - finds 'authenticate' and 'auth'
2. Multiple Words (AND Logic) - query=rate limit - finds knowledge containing both "rate" AND "limit"
3. Quoted Phrases (Exact Position) - query="infinite scroll" - Words must be adjacent and in that order
4. Mixed Queries - query=middleware "rate limit" - "middleware" AND exact phrase "rate limit"
5. Multiple Queries - queries=["authentication", "middleware"] - ANY of these terms


=== php rules ===

## PHP

- Always use curly braces for control structures, even if it has one line.

### Constructors
- Use PHP 8 constructor property promotion in `__construct()`.
    - <code-snippet>public function __construct(public GitHub $github) { }</code-snippet>
- Do not allow empty `__construct()` methods with zero parameters.

### Type Declarations
- Always use explicit return type declarations for methods and functions.
- Use appropriate PHP type hints for method parameters.

<code-snippet name="Explicit Return Types and Method Params" lang="php">
protected function isAccessible(User $user, ?string $path = null): bool
{
    ...
}
</code-snippet>

## Comments
- Prefer PHPDoc blocks over comments. Never use comments within the code itself unless there is something _very_ complex going on.

## PHPDoc Blocks
- Add useful array shape type definitions for arrays when appropriate.

## Enums
- Typically, keys in an Enum should be TitleCase. For example: `FavoritePerson`, `BestLake`, `Monthly`.


=== tests rules ===

## Test Enforcement

- Every change must be programmatically tested. Write a new test or update an existing test, then run the affected tests to make sure they pass.
- Run the minimum number of tests needed to ensure code quality and speed. Use `php artisan test` with a specific filename or filter.


=== laravel/core rules ===

## Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using the `list-artisan-commands` tool.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Database
- Always use proper Eloquent relationship methods with return type hints. Prefer relationship methods over raw queries or manual joins.
- Use Eloquent models and relationships before suggesting raw database queries
- Avoid `DB::`; prefer `Model::query()`. Generate code that leverages Laravel's ORM capabilities rather than bypassing them.
- Generate code that prevents N+1 query problems by using eager loading.
- Use Laravel's query builder for very complex database operations.

### Model Creation
- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `list-artisan-commands` to check the available options to `php artisan make:model`.

### APIs & Eloquent Resources
- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

### Controllers & Validation
- Always create Form Request classes for validation rather than inline validation in controllers. Include both validation rules and custom error messages.
- Check sibling Form Requests to see if the application uses array or string based validation rules.

### Queues
- Use queued jobs for time-consuming operations with the `ShouldQueue` interface.

### Authentication & Authorization
- Use Laravel's built-in authentication and authorization features (gates, policies, Sanctum, etc.).

### URL Generation
- When generating links to other pages, prefer named routes and the `route()` function.

### Configuration
- Use environment variables only in configuration files - never use the `env()` function directly outside of config files. Always use `config('app.name')`, not `env('APP_NAME')`.

### Testing
- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

### Vite Error
- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.


=== laravel/v12 rules ===

## Laravel 12

- Use the `search-docs` tool to get version specific documentation.
- This project upgraded from Laravel 10 without migrating to the new streamlined Laravel file structure.
- This is **perfectly fine** and recommended by Laravel. Follow the existing structure from Laravel 10. We do not to need migrate to the new Laravel structure unless the user explicitly requests that.

### Laravel 10 Structure
- Middleware typically lives in `app/Http/Middleware/` and service providers in `app/Providers/`.
- There is no `bootstrap/app.php` application configuration in a Laravel 10 structure:
    - Middleware registration happens in `app/Http/Kernel.php`
    - Exception handling is in `app/Exceptions/Handler.php`
    - Console commands and schedule register in `app/Console/Kernel.php`
    - Rate limits likely exist in `RouteServiceProvider` or `app/Http/Kernel.php`

### Database
- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.
- Laravel 11 allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models
- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.


=== pint/core rules ===

## Laravel Pint Code Formatter

- You must run `vendor/bin/pint --dirty` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test`, simply run `vendor/bin/pint` to fix any formatting issues.


=== phpunit/core rules ===

## PHPUnit Core

- This application uses PHPUnit for testing. All tests must be written as PHPUnit classes. Use `php artisan make:test --phpunit {name}` to create a new test.
- If you see a test using "Pest", convert it to PHPUnit.
- Every time a test has been updated, run that singular test.
- When the tests relating to your feature are passing, ask the user if they would like to also run the entire test suite to make sure everything is still passing.
- Tests should test all of the happy paths, failure paths, and weird paths.
- You must not remove any tests or test files from the tests directory without approval. These are not temporary or helper files, these are core to the application.

### Running Tests
- Run the minimal number of tests, using an appropriate filter, before finalizing.
- To run all tests: `php artisan test`.
- To run all tests in a file: `php artisan test tests/Feature/ExampleTest.php`.
- To filter on a particular test name: `php artisan test --filter=testName` (recommended after making a change to a related file).


=== tailwindcss/core rules ===

## Tailwind Core

- Use Tailwind CSS classes to style HTML, check and use existing tailwind conventions within the project before writing your own.
- Offer to extract repeated patterns into components that match the project's conventions (i.e. Blade, JSX, Vue, etc..)
- Think through class placement, order, priority, and defaults - remove redundant classes, add classes to parent or child carefully to limit repetition, group elements logically
- You can use the `search-docs` tool to get exact examples from the official documentation when needed.

### Spacing
- When listing items, use gap utilities for spacing, don't use margins.

    <code-snippet name="Valid Flex Gap Spacing Example" lang="html">
        <div class="flex gap-8">
            <div>Superior</div>
            <div>Michigan</div>
            <div>Erie</div>
        </div>
    </code-snippet>


### Dark Mode
- If existing pages and components support dark mode, new pages and components must support dark mode in a similar way, typically using `dark:`.


=== tailwindcss/v3 rules ===

## Tailwind 3

- Always use Tailwind CSS v3 - verify you're using only classes supported by this version.
</laravel-boost-guidelines>

## Project Overview

This is an internal IT asset & operations management system for a multi-branch organization (a Laravel 12 monolith, server-rendered Blade + Alpine.js + Tailwind). It tracks:

- **Repair requests** (`RepairRequest`, `RepairOrder`, `RepairOrderItem`, `RepairMaster`, `RepairTracking`) — IT equipment repair workflow, from request through master assignment to completion, with a separate "orders" system for approval-gated purchases of repair parts.
- **Cartridge replacements** (`CartridgeReplacement`) — printer cartridge swap tracking, tied to a specific printer via `RoomInventory`.
- **Inventory** (`RoomInventory`, `InventoryTemplate`) — equipment tracked per branch/room. `RoomInventory` doubles as both branch equipment records and the central warehouse stock — branch `id = 6` is the reserved "warehouse" branch (see scopes `scopeWarehouse` / `scopeEquipment` in `app/Models/RoomInventory.php`, and the hardcoded `branch_id = 6` filters in `routes/web.php`).
- **Warehouse** (`WarehouseItem`, `WarehouseInventory`, `WarehouseInventoryItem`, `WarehouseMovement`) — a second, older stock-item model with its own movement ledger; still active alongside `RoomInventory`-as-warehouse. When working on warehouse features, check which of the two models a given screen actually uses before assuming.
- **Purchase requests** (`PurchaseRequest`, `PurchaseRequestItem`) — procurement workflow: submit → approve/reject → split → receive → archive.
- **Write-off requests** (`WriteoffRequest`, `WriteoffRequestItem`) — asset disposal workflow: submit → approve/reject → complete → archive.
- **Branches** (`Branch`) and **work logs** (`WorkLog`) for admin/director-facing reporting.
- **Telegram bot integration** — a parallel interface into the same domain (repairs, cartridges, inventory) for on-the-ground staff, plus a webhook API for external notifications. CRM admins (role `admin`, active, linked `telegram_id`) additionally get a work journal (`WorkJournalHandler`, writes `WorkLog` with `status` in_progress/done and `source` telegram) and notes (`NotesHandler`, model `AdminNote`, personal or shared).
- **Admin notes** (`AdminNote`) — personal notes are visible only to their author, shared ones to all admins and read-only to directors; web UI at `/admin-notes`.
- **Users** (`UserController`, admin only) — CRM accounts (no hard delete, only deactivation) and Telegram profiles (`telegram_profiles.banned_at` blocks bot access; the older `is_blocked` flag only means "must re-share contact").

The UI is server-rendered Blade (resources/views), using Alpine.js for interactivity and Tailwind v3 for styling — there is no SPA/JS framework.

### Roles & access control

Authorization is role-string-based (`users.role` column, not a full Spatie-permission setup despite the package being installed). Roles seen in routes: `admin`, `director`, `warehouse_keeper`, `warehouse_manager`. Enforced via the custom `role:...` middleware alias (`App\Http\Middleware\RoleMiddleware`, registered in `bootstrap/app.php`) — it also rejects deactivated users (`is_active = false`). `routes/web.php` groups routes by role; check the surrounding `Route::middleware('role:...')` group before adding a new route to know which roles should see it.

**Application structure (verified 2026-12-14, overrides the generic Boost note above):** this app uses the Laravel 11+ layout. `bootstrap/app.php` is the source of truth — the `role` middleware alias is registered there; service providers are listed in `bootstrap/providers.php`; console commands are closures in `routes/console.php` or auto-discovered classes in `app/Console/Commands/`. There is no `app/Console/Kernel.php` and no `app/Exceptions/Handler.php`; `app/Http/Kernel.php` is a leftover and is not loaded.

### Telegram bot architecture

The live/loaded Telegram classes are `app/Services/Telegram/Handlers/{RepairHandler,CartridgeHandler,InventoryHandler,AdminHandler}.php` (the `Handlers/` subdirectory) plus `TelegramService`, `KeyboardService`, `MessageCacheService`, `MessageHandler`, `CallbackHandler`, `StateManager`, `ReplyKeyboardService`, `TelegramProfileService` directly under `app/Services/Telegram/` — all registered in `App\Providers\TelegramServiceProvider` and used by `App\Http\Controllers\Api\TelegramBotController`. No file should ever be created at `app/Services/Telegram/*Handler.php` (outside the `Handlers/` subdirectory) — that historically caused a dead-code FQCN collision (duplicate `RepairHandler`/`InventoryHandler` files declaring `namespace App\Services\Telegram\Handlers;` while physically living one level up) that has since been cleaned up. `MessageCacheService` exists specifically to avoid Telegram's "message is not modified" API error when editing messages; use `$telegram->editMessageSafe(...)` for edits that might fail. See `README_Telegram_Setup.md` for webhook setup/debug commands (`telegram:set-webhook`, `telegram:webhook-info`, `telegram:test-bot`, `support:create-admin`, `support:stats`).

## Commands

```bash
# Full dev environment (server + queue worker + log tail + vite), matches `composer dev`
composer run dev

# Frontend only
npm run dev      # vite dev server
npm run build    # production build

# Tests
php artisan test                                  # full suite
php artisan test tests/Feature/WorkLogTest.php     # single file
php artisan test --filter=testName                 # by test name

# Code style (run before finalizing any PHP change)
vendor/bin/pint --dirty

# Artisan project-specific commands
php artisan telegram:set-webhook
php artisan telegram:webhook-info
php artisan telegram:test-bot
php artisan telegram:delete-webhook
php artisan telegram:set-commands          # register the "/" command menu (default + per-chat for directors/CRM admins); --reset removes it
php artisan support:create-admin {telegram_id} {name}
php artisan support:stats
php artisan support:clear-old-states
```

Tests run against an in-memory SQLite DB (`phpunit.xml`), so no local DB setup is needed to run the suite. `phpunit.xml` forces a fake Telegram token and `tests/TestCase.php` calls `Http::preventStrayRequests()` — every outgoing HTTP call in a test must be faked. Production is MySQL; a few pages use MySQL-only SQL and cannot render on SQLite, and the SQLite `users.role` enum rejects `warehouse_manager`.

## Mobile-first UI (hard requirement)

The team uses the site mostly from phones. At 360px width no page may scroll horizontally and no table may require a sideways swipe. Shared rules live in `resources/css/app.css` (run `npm run build` after changing it or adding Tailwind classes):

- Read-only tables: add `table-stack` to the `<table>` — under 768px each row becomes a card; desktop is untouched.
- `<td data-label="Статус">` renders label left / value right; a cell without `data-label` spans the full width.
- Cell modifiers: `stack-title` (primary cell, first and bold), `stack-full` (label above value, for long text and inputs), `stack-actions` (buttons last, wrapped), `stack-hide` (hidden in card form).
- `<thead class="stack-head">` + `<th data-label>` keeps a "select all" header card. Rows built by JS/Alpine need the same classes and labels.
- Rows of heading + buttons must wrap; new pages should prefer card grids over tables.

## Working mode: orchestrator + agents

The main session acts as a conductor: it plans, splits work, briefs the project agents in `.claude/agents/` (`laravel-web`, `telegram-bot`, `mobile-ui`) and verifies their results; it does not write feature code itself. Each brief states the goal and why, the exact file scope and the files NOT to touch (parallel agents must not share files), contracts shared with other agents, how to run PHP/tests, and the expected report.
