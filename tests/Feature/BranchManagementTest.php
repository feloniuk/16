<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BranchManagementTest extends TestCase
{
    use RefreshDatabase;

    private const WAREHOUSE_BRANCH_ID = 6;

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonAdminRoles(): array
    {
        return [
            'director' => ['director'],
            'warehouse_keeper' => ['warehouse_keeper'],
        ];
    }

    private function makeUser(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function makeWarehouseBranch(): Branch
    {
        return Branch::factory()->create(['id' => self::WAREHOUSE_BRANCH_ID, 'name' => 'Склад']);
    }

    public function test_admin_sees_management_controls_on_the_index(): void
    {
        $branch = Branch::factory()->create(['name' => 'Поліклініка №1']);

        $response = $this->actingAs($this->makeUser())->get(route('branches.index'));

        $response->assertOk();
        $response->assertSee('Поліклініка №1');
        $response->assertSee('Додати філію');
        $response->assertSee(route('branches.create'), false);
        $response->assertSee(route('branches.edit', $branch), false);
        $response->assertSee(route('branches.show', $branch), false);
        $response->assertSee('Перегляд');
        $response->assertDontSee('Просмотр');
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_sees_the_index_without_management_controls(string $role): void
    {
        $branch = Branch::factory()->create(['name' => 'Поліклініка №1']);

        $response = $this->actingAs($this->makeUser($role))->get(route('branches.index'));

        $response->assertOk();
        $response->assertSee('Поліклініка №1');
        $response->assertSee(route('branches.show', $branch), false);
        $response->assertDontSee('Додати філію');
        $response->assertDontSee('Редагувати');
        $response->assertDontSee(route('branches.create'), false);
        $response->assertDontSee(route('branches.edit', $branch), false);
    }

    public function test_index_renders_without_branches_and_with_quotes_in_the_name(): void
    {
        $admin = $this->makeUser();

        $this->actingAs($admin)->get(route('branches.index'))->assertOk()->assertSee('Філій ще не додано');

        Branch::factory()->create(['name' => "Амбулаторія \"Здоров'я\""]);

        $this->actingAs($admin)->get(route('branches.index'))->assertOk()->assertSee("Амбулаторія \"Здоров'я\"");
    }

    public function test_create_and_edit_pages_render_for_admin(): void
    {
        $admin = $this->makeUser();
        $branch = Branch::factory()->create(['name' => 'Стаціонар']);

        $this->actingAs($admin)->get(route('branches.create'))
            ->assertOk()
            ->assertViewIs('branches.create')
            ->assertSee('Назва філії');

        $this->actingAs($admin)->get(route('branches.edit', $branch))
            ->assertOk()
            ->assertViewIs('branches.edit')
            ->assertSee('Стаціонар')
            ->assertSee('name="is_active"', false);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_cannot_open_or_submit_management_pages(string $role): void
    {
        $user = $this->makeUser($role);
        $branch = Branch::factory()->create(['name' => 'Стаціонар']);

        $this->actingAs($user)->get(route('branches.create'))->assertForbidden();
        $this->actingAs($user)->get(route('branches.edit', $branch))->assertForbidden();
        $this->actingAs($user)->post(route('branches.store'), ['name' => 'Нова'])->assertForbidden();
        $this->actingAs($user)->patch(route('branches.update', $branch), ['name' => 'Інша'])->assertForbidden();

        $this->assertSame(1, Branch::count());
        $this->assertSame('Стаціонар', $branch->fresh()->name);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('branches.create'))->assertRedirect(route('login'));
    }

    public function test_admin_creates_an_active_branch(): void
    {
        $response = $this->actingAs($this->makeUser())->post(route('branches.store'), ['name' => 'Нова амбулаторія']);

        $response->assertRedirect(route('branches.index'));
        $response->assertSessionHas('success', 'Філію створено');
        $this->assertDatabaseHas('branches', ['name' => 'Нова амбулаторія', 'is_active' => true]);
    }

    public function test_store_rejects_empty_duplicate_and_too_long_names(): void
    {
        $admin = $this->makeUser();
        Branch::factory()->create(['name' => 'Існуюча']);

        $this->actingAs($admin)->post(route('branches.store'), ['name' => ''])
            ->assertRedirect(route('branches.create'))
            ->assertSessionHasErrors(['name' => 'Вкажіть назву філії']);

        $this->actingAs($admin)->from(route('branches.create'))->post(route('branches.store'), ['name' => 'Існуюча'])
            ->assertRedirect(route('branches.create'))
            ->assertSessionHasErrors(['name' => 'Філія з такою назвою вже існує']);

        $this->actingAs($admin)->post(route('branches.store'), ['name' => str_repeat('а', 256)])
            ->assertSessionHasErrors('name');

        $this->assertSame(1, Branch::count());
    }

    public function test_admin_renames_and_deactivates_a_branch(): void
    {
        $branch = Branch::factory()->create(['name' => 'Стара назва', 'is_active' => true]);

        $response = $this->actingAs($this->makeUser())->patch(route('branches.update', $branch), [
            'name' => 'Нова назва',
            'is_active' => '0',
        ]);

        $response->assertRedirect(route('branches.index'));
        $response->assertSessionHas('success', 'Філію оновлено');
        $this->assertSame('Нова назва', $branch->fresh()->name);
        $this->assertFalse($branch->fresh()->is_active);
    }

    public function test_admin_reactivates_a_branch(): void
    {
        $branch = Branch::factory()->create(['is_active' => false]);

        $this->actingAs($this->makeUser())->patch(route('branches.update', $branch), [
            'name' => $branch->name,
            'is_active' => '1',
        ])->assertRedirect(route('branches.index'));

        $this->assertTrue($branch->fresh()->is_active);
    }

    public function test_update_without_status_keeps_the_current_status(): void
    {
        $branch = Branch::factory()->create(['name' => 'Стара назва', 'is_active' => true]);

        $this->actingAs($this->makeUser())->patch(route('branches.update', $branch), ['name' => 'Тільки назва'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Тільки назва', $branch->fresh()->name);
        $this->assertTrue($branch->fresh()->is_active);
    }

    public function test_update_rejects_duplicate_name_but_allows_keeping_own_name(): void
    {
        $admin = $this->makeUser();
        Branch::factory()->create(['name' => 'Зайнята']);
        $branch = Branch::factory()->create(['name' => 'Моя']);

        $this->actingAs($admin)->patch(route('branches.update', $branch), ['name' => 'Зайнята'])
            ->assertRedirect(route('branches.edit', $branch))
            ->assertSessionHasErrors(['name' => 'Філія з такою назвою вже існує']);

        $this->actingAs($admin)->patch(route('branches.update', $branch), ['name' => 'Моя', 'is_active' => 'так'])
            ->assertSessionHasErrors('is_active');

        $this->actingAs($admin)->patch(route('branches.update', $branch), ['name' => 'Моя'])
            ->assertRedirect(route('branches.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Моя', $branch->fresh()->name);
    }

    public function test_warehouse_branch_cannot_be_deactivated_but_can_be_renamed(): void
    {
        $admin = $this->makeUser();
        $warehouse = $this->makeWarehouseBranch();

        $this->actingAs($admin)->patch(route('branches.update', $warehouse), ['name' => 'Склад', 'is_active' => '0'])
            ->assertRedirect(route('branches.edit', $warehouse))
            ->assertSessionHasErrors(['is_active' => 'Філію складу не можна деактивувати']);

        $this->assertTrue($warehouse->fresh()->is_active);

        $this->actingAs($admin)->patch(route('branches.update', $warehouse), ['name' => 'Центральний склад', 'is_active' => '1'])
            ->assertRedirect(route('branches.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Центральний склад', $warehouse->fresh()->name);
        $this->assertTrue($warehouse->fresh()->is_active);
    }

    public function test_warehouse_branch_edit_page_has_no_status_switch(): void
    {
        $warehouse = $this->makeWarehouseBranch();

        $this->actingAs($this->makeUser())->get(route('branches.edit', $warehouse))
            ->assertOk()
            ->assertDontSee('name="is_active"', false)
            ->assertSee('не можна деактивувати');
    }

    public function test_branches_cannot_be_deleted(): void
    {
        $admin = $this->makeUser();
        $warehouse = $this->makeWarehouseBranch();
        $branch = Branch::factory()->create();

        $this->assertFalse(Route::has('branches.destroy'));
        $this->actingAs($admin)->delete('/branches/'.$warehouse->id)->assertStatus(405);
        $this->actingAs($admin)->delete('/branches/'.$branch->id)->assertStatus(405);

        $this->assertSame(2, Branch::count());
    }

    public function test_edit_page_of_a_missing_branch_is_not_found(): void
    {
        $this->actingAs($this->makeUser())->get('/branches/999/edit')->assertNotFound();
    }
}
