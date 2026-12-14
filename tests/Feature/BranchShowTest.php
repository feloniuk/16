<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\RepairRequest;
use App\Models\RoomInventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BranchShowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function allowedRoles(): array
    {
        return [
            'admin' => ['admin'],
            'director' => ['director'],
            'warehouse_keeper' => ['warehouse_keeper'],
        ];
    }

    private function makeUser(string $role, bool $isActive = true): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => $isActive]);
    }

    private function makeEquipment(Branch $branch, string $roomNumber, string $equipmentType): RoomInventory
    {
        return RoomInventory::create([
            'admin_telegram_id' => 0,
            'branch_id' => $branch->id,
            'room_number' => $roomNumber,
            'equipment_type' => $equipmentType,
            'quantity' => 1,
            'unit' => 'шт',
        ]);
    }

    #[DataProvider('allowedRoles')]
    public function test_branch_page_renders_for_allowed_roles(string $role): void
    {
        $branch = Branch::factory()->create(['name' => 'Поліклініка Центральна']);

        $response = $this->actingAs($this->makeUser($role))->get(route('branches.show', $branch));

        $response->assertOk();
        $response->assertViewIs('branches.show');
        $response->assertSee('Поліклініка Центральна');
        $response->assertSee('Активна');
    }

    public function test_branch_page_shows_rooms_equipment_and_recent_repairs(): void
    {
        $branch = Branch::factory()->create();
        $otherBranch = Branch::factory()->create();

        $this->makeEquipment($branch, '101', 'Принтер');
        $this->makeEquipment($branch, '101', 'Монітор');
        $this->makeEquipment($branch, '202', 'Принтер');
        $this->makeEquipment($otherBranch, '909', 'Сканер чужої філії');

        $repair = RepairRequest::create([
            'user_telegram_id' => 12345,
            'branch_id' => $branch->id,
            'room_number' => '101',
            'description' => 'Не друкує принтер у реєстратурі',
            'status' => 'нова',
        ]);

        $response = $this->actingAs($this->makeUser('admin'))->get(route('branches.show', $branch));

        $response->assertOk();
        $response->assertSee('Кабінет 101');
        $response->assertSee('Кабінет 202');
        $response->assertDontSee('Кабінет 909');
        $response->assertDontSee('Сканер чужої філії');
        $response->assertSee('Не друкує принтер у реєстратурі');
        $response->assertSee(route('repairs.show', $repair), false);
        $response->assertViewHas('rooms', fn ($rooms): bool => $rooms->count() === 2
            && (int) $rooms->firstWhere('room_number', '101')->items_count === 2);
        $response->assertViewHas('equipmentTypes', fn ($types): bool => $types->first()->equipment_type === 'Принтер'
            && (int) $types->first()->items_count === 2);
        $response->assertViewHas('branch', fn (Branch $viewBranch): bool => $viewBranch->inventory_count === 3
            && $viewBranch->repair_requests_count === 1);
    }

    public function test_empty_branch_page_renders_placeholders(): void
    {
        $branch = Branch::factory()->create(['is_active' => false]);

        $response = $this->actingAs($this->makeUser('director'))->get(route('branches.show', $branch));

        $response->assertOk();
        $response->assertSee('Неактивна');
        $response->assertSee('У цій філії ще немає обладнання');
        $response->assertSee('Заявок на ремонт ще не було');
    }

    public function test_admin_only_links_are_hidden_from_other_roles(): void
    {
        $branch = Branch::factory()->create();

        $adminResponse = $this->actingAs($this->makeUser('admin'))->get(route('branches.show', $branch));
        $adminResponse->assertSee('Кабінети та зміни');
        $adminResponse->assertDontSee('Аналітика філії');

        $keeperResponse = $this->actingAs($this->makeUser('warehouse_keeper'))->get(route('branches.show', $branch));
        $keeperResponse->assertDontSee('Кабінети та зміни');
        $keeperResponse->assertDontSee('Аналітика філії');

        $directorResponse = $this->actingAs($this->makeUser('director'))->get(route('branches.show', $branch));
        $directorResponse->assertDontSee('Кабінети та зміни');
        $directorResponse->assertSee(route('branch-analytics.show', $branch), false);
    }

    public function test_missing_branch_returns_not_found(): void
    {
        $response = $this->actingAs($this->makeUser('admin'))->get('/branches/999999');

        $response->assertNotFound();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $branch = Branch::factory()->create();

        $this->get(route('branches.show', $branch))->assertRedirect(route('login'));
    }

    public function test_role_without_access_is_forbidden_and_deactivated_user_is_sent_to_login(): void
    {
        $branch = Branch::factory()->create();

        $this->actingAs($this->makeUser('user'))
            ->get(route('branches.show', $branch))
            ->assertForbidden();

        $this->actingAs($this->makeUser('admin', false))
            ->get(route('branches.show', $branch))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
