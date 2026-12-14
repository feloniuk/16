<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CartridgeReplacement;
use App\Models\RepairRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /api/internal/{repairs,cartridges}/monthly used orderBy('year', 'month') (an invalid sort direction)
 * and MySQL-only YEAR()/MONTH(), so both answered HTTP 500 on every database.
 */
class InternalMonthlyStatsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-14 10:00:00');
        $this->branch = Branch::factory()->create();
    }

    private function makeUser(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function makeRepair(string $createdAt): void
    {
        $repair = RepairRequest::create([
            'user_telegram_id' => 12345,
            'branch_id' => $this->branch->id,
            'room_number' => '101',
            'description' => 'Не працює',
            'status' => 'нова',
        ]);
        $repair->forceFill(['created_at' => $createdAt])->save();
    }

    private function makeCartridge(string $createdAt): void
    {
        $cartridge = CartridgeReplacement::create([
            'user_telegram_id' => 12345,
            'branch_id' => $this->branch->id,
            'room_number' => '202',
            'printer_info' => 'HP LaserJet',
            'cartridge_type' => 'HP 85A',
            'replacement_date' => '2026-12-01',
        ]);
        $cartridge->forceFill(['created_at' => $createdAt])->save();
    }

    public function test_repairs_are_counted_per_month_oldest_first_across_a_year_boundary(): void
    {
        $this->makeRepair('2026-12-02 09:00:00');
        $this->makeRepair('2026-01-01 09:00:00');
        $this->makeRepair('2026-12-10 09:00:00');
        $this->makeRepair('2026-07-20 09:00:00');
        $this->makeRepair('2026-11-30 23:59:00');

        $this->actingAs($this->makeUser())
            ->getJson(route('internal.repairs.monthly'))
            ->assertOk()
            ->assertExactJson([
                ['year' => 2026, 'month' => 7, 'count' => 1],
                ['year' => 2026, 'month' => 11, 'count' => 1],
                ['year' => 2026, 'month' => 12, 'count' => 2],
            ]);
    }

    public function test_months_older_than_six_months_are_left_out(): void
    {
        $this->makeRepair('2026-06-13 09:00:00');
        $this->makeRepair('2026-06-15 09:00:00');

        $this->actingAs($this->makeUser())
            ->getJson(route('internal.repairs.monthly'))
            ->assertOk()
            ->assertExactJson([
                ['year' => 2026, 'month' => 6, 'count' => 1],
            ]);
    }

    public function test_cartridges_are_counted_per_month(): void
    {
        $this->travelTo('2027-02-10 10:00:00');
        $this->makeCartridge('2026-12-31 18:00:00');
        $this->makeCartridge('2027-01-05 08:00:00');
        $this->makeCartridge('2027-01-25 08:00:00');

        $this->actingAs($this->makeUser())
            ->getJson(route('internal.cartridges.monthly'))
            ->assertOk()
            ->assertExactJson([
                ['year' => 2026, 'month' => 12, 'count' => 1],
                ['year' => 2027, 'month' => 1, 'count' => 2],
            ]);
    }

    public function test_empty_tables_give_an_empty_list(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->getJson(route('internal.repairs.monthly'))->assertOk()->assertExactJson([]);
        $this->actingAs($user)->getJson(route('internal.cartridges.monthly'))->assertOk()->assertExactJson([]);
    }

    public function test_guests_are_rejected(): void
    {
        $this->getJson(route('internal.repairs.monthly'))->assertUnauthorized();
        $this->getJson(route('internal.cartridges.monthly'))->assertUnauthorized();
    }
}
