<?php

namespace Tests\Feature;

use App\Models\TelegramProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Secret-Pass-123';

    private function makeUser(string $role, array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role' => $role, 'is_active' => true], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeTelegramProfile(int $telegramUserId, array $attributes = []): TelegramProfile
    {
        return TelegramProfile::create(array_merge([
            'telegram_user_id' => $telegramUserId,
            'telegram_chat_id' => $telegramUserId,
            'username' => 'user'.$telegramUserId,
            'first_name' => 'Тест',
            'last_name' => 'Бот'.$telegramUserId,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validUserPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Новий Користувач',
            'email' => 'new.user@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'role' => 'warehouse_keeper',
            'telegram_id' => '',
            'is_active' => '1',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function updatePayload(User $user, array $overrides = []): array
    {
        return array_merge([
            'name' => $user->name,
            'email' => $user->email,
            'password' => '',
            'password_confirmation' => '',
            'role' => $user->role,
            'telegram_id' => $user->telegram_id ?? '',
            'is_active' => $user->is_active ? '1' : '0',
        ], $overrides);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('users.index'))->assertRedirect(route('login'));
    }

    public function test_admin_sees_users_tab(): void
    {
        $admin = $this->makeUser('admin', ['name' => 'Головний Адмін']);
        $keeper = $this->makeUser('warehouse_keeper', ['name' => 'Комірник Петро', 'is_active' => false]);

        $response = $this->actingAs($admin)->get(route('users.index'));

        $response->assertOk();
        $response->assertViewIs('users.index');
        $response->assertViewHas('tab', 'users');
        $response->assertSee('Головний Адмін');
        $response->assertSee('Комірник Петро');
        $response->assertSee('Деактивований');
        $response->assertSee(route('users.toggle-active', $keeper), false);
        $response->assertDontSee(route('users.toggle-active', $admin), false);
    }

    public function test_admin_sees_telegram_tab_with_linked_account_and_ban_state(): void
    {
        $admin = $this->makeUser('admin');
        $keeper = $this->makeUser('warehouse_keeper', ['name' => 'Комірник Петро', 'telegram_id' => 111001]);
        $this->makeTelegramProfile(111001, ['first_name' => 'Петро', 'last_name' => 'Телеграмний']);
        $this->makeTelegramProfile(111002, ['first_name' => 'Заблокований', 'last_name' => 'Гість', 'banned_at' => now()]);

        $response = $this->actingAs($admin)->get(route('users.index', ['tab' => 'telegram']));

        $response->assertOk();
        $response->assertViewHas('tab', 'telegram');
        $response->assertSee('Петро Телеграмний');
        $response->assertSee('Комірник Петро');
        $response->assertSee('Заблокований Гість');
        $response->assertSee('Розблокувати');
        $response->assertSee(route('users.edit', $keeper), false);
    }

    public function test_search_filters_users_and_telegram_profiles(): void
    {
        $admin = $this->makeUser('admin', ['name' => 'Головний Адмін']);
        $this->makeUser('warehouse_keeper', ['name' => 'Комірник Петро']);
        $this->makeTelegramProfile(111001, ['first_name' => 'Оксана', 'last_name' => 'Перша']);
        $this->makeTelegramProfile(111002, ['first_name' => 'Марія', 'last_name' => 'Друга']);

        $users = $this->actingAs($admin)->get(route('users.index', ['search' => 'Петро']));
        $users->assertSee('Комірник Петро');
        $this->assertSame(['Комірник Петро'], $users->viewData('users')->pluck('name')->all());

        $telegram = $this->actingAs($admin)->get(route('users.index', ['tab' => 'telegram', 'search' => 'Оксана']));
        $telegram->assertSee('Оксана Перша');
        $telegram->assertDontSee('Марія Друга');
    }

    public function test_create_and_edit_forms_render_for_admin(): void
    {
        $admin = $this->makeUser('admin');
        $keeper = $this->makeUser('warehouse_keeper', ['name' => 'Комірник Петро']);

        $this->actingAs($admin)->get(route('users.create'))->assertOk()->assertSee('Завідувач складу');
        $this->actingAs($admin)->get(route('users.edit', $keeper))->assertOk()->assertSee('Комірник Петро');
    }

    public function test_non_admin_roles_are_forbidden_on_every_users_route(): void
    {
        $target = $this->makeUser('warehouse_keeper');
        $profile = $this->makeTelegramProfile(111001);

        foreach (['director', 'warehouse_keeper'] as $role) {
            $actor = $this->makeUser($role);

            $this->actingAs($actor)->get(route('users.index'))->assertForbidden();
            $this->actingAs($actor)->get(route('users.index', ['tab' => 'telegram']))->assertForbidden();
            $this->actingAs($actor)->get(route('users.create'))->assertForbidden();
            $this->actingAs($actor)->post(route('users.store'), $this->validUserPayload())->assertForbidden();
            $this->actingAs($actor)->get(route('users.edit', $target))->assertForbidden();
            $this->actingAs($actor)->put(route('users.update', $target), $this->updatePayload($target, ['role' => 'admin']))->assertForbidden();
            $this->actingAs($actor)->patch(route('users.toggle-active', $target))->assertForbidden();
            $this->actingAs($actor)->patch(route('users.reset-password', $target))->assertForbidden();
            $this->actingAs($actor)->patch(route('telegram-profiles.toggle-ban', $profile))->assertForbidden();
        }

        $this->assertDatabaseMissing('users', ['email' => 'new.user@example.com']);
        $target->refresh();
        $this->assertSame('warehouse_keeper', $target->role);
        $this->assertTrue($target->is_active);
        $this->assertNull($profile->refresh()->banned_at);
    }

    public function test_admin_can_create_user_with_hashed_password_and_without_telegram_id(): void
    {
        $admin = $this->makeUser('admin');

        $response = $this->actingAs($admin)->post(route('users.store'), $this->validUserPayload(['role' => 'director']));

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('success');

        $user = User::where('email', 'new.user@example.com')->firstOrFail();
        $this->assertSame('Новий Користувач', $user->name);
        $this->assertSame('director', $user->role);
        $this->assertNull($user->telegram_id);
        $this->assertTrue($user->is_active);
        $this->assertNotSame(self::PASSWORD, $user->password);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
    }

    public function test_admin_can_create_inactive_user_with_telegram_id(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('users.store'), $this->validUserPayload([
            'role' => 'admin',
            'telegram_id' => '555000111',
            'is_active' => '0',
        ]))->assertRedirect(route('users.index'));

        $user = User::where('email', 'new.user@example.com')->firstOrFail();
        $this->assertSame('admin', $user->role);
        $this->assertSame(555000111, (int) $user->telegram_id);
        $this->assertFalse($user->is_active);
    }

    public function test_created_user_can_log_in_with_given_password(): void
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post(route('users.store'), $this->validUserPayload());
        $this->post(route('logout'));

        $this->post(route('login'), ['email' => 'new.user@example.com', 'password' => self::PASSWORD]);

        $this->assertAuthenticatedAs(User::where('email', 'new.user@example.com')->firstOrFail());
    }

    public function test_store_rejects_duplicate_email(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeUser('director', ['email' => 'taken@example.com']);

        $this->actingAs($admin)->post(route('users.store'), $this->validUserPayload(['email' => 'taken@example.com']))
            ->assertSessionHasErrors(['email' => 'Користувач з таким email вже існує']);

        $this->assertSame(1, User::where('email', 'taken@example.com')->count());
    }

    public function test_store_rejects_duplicate_telegram_id(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeUser('director', ['telegram_id' => 777]);

        $this->actingAs($admin)->post(route('users.store'), $this->validUserPayload(['telegram_id' => '777']))
            ->assertSessionHasErrors(['telegram_id']);

        $this->assertDatabaseMissing('users', ['email' => 'new.user@example.com']);
    }

    public function test_store_rejects_bad_role_non_numeric_telegram_id_and_missing_fields(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('users.store'), $this->validUserPayload(['role' => 'superuser']))
            ->assertSessionHasErrors(['role' => 'Невідома роль']);
        $this->actingAs($admin)->post(route('users.store'), $this->validUserPayload(['role' => 'user']))
            ->assertSessionHasErrors(['role']);
        $this->actingAs($admin)->post(route('users.store'), $this->validUserPayload(['telegram_id' => 'abc']))
            ->assertSessionHasErrors(['telegram_id']);
        $this->actingAs($admin)->post(route('users.store'), [])
            ->assertSessionHasErrors(['name', 'email', 'password', 'role']);

        $this->assertDatabaseMissing('users', ['email' => 'new.user@example.com']);
    }

    public function test_store_requires_password_confirmation(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('users.store'), $this->validUserPayload(['password_confirmation' => 'Other-Pass-456']))
            ->assertSessionHasErrors(['password' => 'Паролі не збігаються']);
        $this->actingAs($admin)->post(route('users.store'), $this->validUserPayload(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertSessionHasErrors(['password']);

        $this->assertDatabaseMissing('users', ['email' => 'new.user@example.com']);
    }

    public function test_update_without_password_keeps_old_password(): void
    {
        $admin = $this->makeUser('admin');
        $keeper = $this->makeUser('warehouse_keeper', ['password' => Hash::make('Old-Pass-123')]);
        $oldHash = $keeper->password;

        $response = $this->actingAs($admin)->put(route('users.update', $keeper), $this->updatePayload($keeper, [
            'name' => 'Перейменований',
            'email' => 'renamed@example.com',
            'role' => 'director',
            'telegram_id' => '424242',
        ]));

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHasNoErrors();

        $keeper->refresh();
        $this->assertSame('Перейменований', $keeper->name);
        $this->assertSame('renamed@example.com', $keeper->email);
        $this->assertSame('director', $keeper->role);
        $this->assertSame(424242, (int) $keeper->telegram_id);
        $this->assertSame($oldHash, $keeper->password);
        $this->assertTrue(Hash::check('Old-Pass-123', $keeper->password));
    }

    public function test_update_with_password_changes_it(): void
    {
        $admin = $this->makeUser('admin');
        $keeper = $this->makeUser('warehouse_keeper', ['password' => Hash::make('Old-Pass-123')]);

        $this->actingAs($admin)->put(route('users.update', $keeper), $this->updatePayload($keeper, [
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ]))->assertRedirect(route('users.index'));

        $keeper->refresh();
        $this->assertTrue(Hash::check(self::PASSWORD, $keeper->password));
        $this->assertFalse(Hash::check('Old-Pass-123', $keeper->password));
    }

    public function test_update_validation(): void
    {
        $admin = $this->makeUser('admin');
        $other = $this->makeUser('director', ['email' => 'taken@example.com', 'telegram_id' => 777]);
        $keeper = $this->makeUser('warehouse_keeper', ['telegram_id' => 888]);

        $this->actingAs($admin)->put(route('users.update', $keeper), $this->updatePayload($keeper, ['email' => 'taken@example.com']))
            ->assertSessionHasErrors(['email']);
        $this->actingAs($admin)->put(route('users.update', $keeper), $this->updatePayload($keeper, ['telegram_id' => '777']))
            ->assertSessionHasErrors(['telegram_id']);
        $this->actingAs($admin)->put(route('users.update', $keeper), $this->updatePayload($keeper, ['role' => 'superuser']))
            ->assertSessionHasErrors(['role']);
        $this->actingAs($admin)->put(route('users.update', $keeper), $this->updatePayload($keeper, ['password' => self::PASSWORD, 'password_confirmation' => 'nope']))
            ->assertSessionHasErrors(['password']);

        $this->actingAs($admin)->put(route('users.update', $keeper), $this->updatePayload($keeper))
            ->assertSessionHasNoErrors();

        $this->assertSame('taken@example.com', $other->refresh()->email);
        $this->assertSame(888, (int) $keeper->refresh()->telegram_id);
    }

    public function test_update_can_clear_telegram_id(): void
    {
        $admin = $this->makeUser('admin');
        $keeper = $this->makeUser('warehouse_keeper', ['telegram_id' => 888]);

        $this->actingAs($admin)->put(route('users.update', $keeper), $this->updatePayload($keeper, ['telegram_id' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull($keeper->refresh()->telegram_id);
    }

    public function test_admin_cannot_demote_or_deactivate_self_via_update(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeUser('admin');

        $demote = $this->actingAs($admin)->from(route('users.edit', $admin))
            ->put(route('users.update', $admin), $this->updatePayload($admin, ['role' => 'director']));
        $demote->assertRedirect(route('users.edit', $admin));
        $demote->assertSessionHas('error');

        $deactivate = $this->actingAs($admin)->from(route('users.edit', $admin))
            ->put(route('users.update', $admin), $this->updatePayload($admin, ['is_active' => '0']));
        $deactivate->assertRedirect(route('users.edit', $admin));
        $deactivate->assertSessionHas('error');

        $admin->refresh();
        $this->assertSame('admin', $admin->role);
        $this->assertTrue($admin->is_active);
    }

    public function test_admin_can_update_own_name_and_password(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->put(route('users.update', $admin), $this->updatePayload($admin, [
            'name' => 'Нове Імʼя',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ]))->assertRedirect(route('users.index'));

        $admin->refresh();
        $this->assertSame('Нове Імʼя', $admin->name);
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password));
    }

    public function test_admin_cannot_toggle_own_activity(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeUser('admin');

        $response = $this->actingAs($admin)->from(route('users.index'))->patch(route('users.toggle-active', $admin));

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('error');
        $this->assertTrue($admin->refresh()->is_active);
    }

    public function test_other_admin_can_be_demoted_or_deactivated_while_another_active_admin_remains(): void
    {
        $admin = $this->makeUser('admin');
        $secondAdmin = $this->makeUser('admin');
        $thirdAdmin = $this->makeUser('admin');

        $this->actingAs($admin)->put(route('users.update', $secondAdmin), $this->updatePayload($secondAdmin, ['role' => 'director']))
            ->assertRedirect(route('users.index'));
        $this->actingAs($admin)->patch(route('users.toggle-active', $thirdAdmin))->assertSessionHas('success');

        $this->assertSame('director', $secondAdmin->refresh()->role);
        $this->assertFalse($thirdAdmin->refresh()->is_active);
    }

    /**
     * The acting admin is deactivated directly in the database after login, which makes the
     * edited user the only active admin left — the last-admin guard is checked on its own here.
     */
    public function test_last_active_admin_guard_blocks_update_and_toggle(): void
    {
        $actor = $this->makeUser('admin');
        $lastAdmin = $this->makeUser('admin');
        $this->withoutMiddleware(\App\Http\Middleware\RoleMiddleware::class);
        $this->actingAs($actor);
        User::whereKey($actor->id)->update(['is_active' => false]);

        $demote = $this->from(route('users.edit', $lastAdmin))
            ->put(route('users.update', $lastAdmin), $this->updatePayload($lastAdmin, ['role' => 'director']));
        $demote->assertRedirect(route('users.edit', $lastAdmin));
        $demote->assertSessionHas('error', 'У системі має залишатися хоча б один активний адміністратор');

        $deactivate = $this->from(route('users.edit', $lastAdmin))
            ->put(route('users.update', $lastAdmin), $this->updatePayload($lastAdmin, ['is_active' => '0']));
        $deactivate->assertSessionHas('error', 'У системі має залишатися хоча б один активний адміністратор');

        $toggle = $this->from(route('users.index'))->patch(route('users.toggle-active', $lastAdmin));
        $toggle->assertRedirect(route('users.index'));
        $toggle->assertSessionHas('error', 'У системі має залишатися хоча б один активний адміністратор');

        $lastAdmin->refresh();
        $this->assertSame('admin', $lastAdmin->role);
        $this->assertTrue($lastAdmin->is_active);
    }

    public function test_toggle_active_works_both_ways_for_another_user(): void
    {
        $admin = $this->makeUser('admin');
        $keeper = $this->makeUser('warehouse_keeper');

        $off = $this->actingAs($admin)->from(route('users.index'))->patch(route('users.toggle-active', $keeper));
        $off->assertRedirect(route('users.index'));
        $off->assertSessionHas('success');
        $this->assertFalse($keeper->refresh()->is_active);

        $on = $this->actingAs($admin)->from(route('users.index'))->patch(route('users.toggle-active', $keeper));
        $on->assertSessionHas('success');
        $this->assertTrue($keeper->refresh()->is_active);
    }

    public function test_reset_password_changes_hash_and_flashes_temporary_password(): void
    {
        $admin = $this->makeUser('admin');
        $keeper = $this->makeUser('warehouse_keeper', ['password' => Hash::make('Old-Pass-123')]);
        $oldHash = $keeper->password;

        $response = $this->actingAs($admin)->from(route('users.index'))->patch(route('users.reset-password', $keeper));

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('temporary_password');

        $temporary = session('temporary_password');
        $keeper->refresh();
        $this->assertSame($keeper->email, $temporary['email']);
        $this->assertSame($keeper->name, $temporary['user']);
        $this->assertSame(12, strlen($temporary['password']));
        $this->assertNotSame($oldHash, $keeper->password);
        $this->assertTrue(Hash::check($temporary['password'], $keeper->password));
        $this->assertFalse(Hash::check('Old-Pass-123', $keeper->password));

        $this->actingAs($admin)->get(route('users.index'))->assertSee($temporary['password']);
    }

    public function test_telegram_ban_toggle_sets_and_clears_banned_at(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeUser('warehouse_keeper', ['telegram_id' => 111001]);
        $profile = $this->makeTelegramProfile(111001);

        $ban = $this->actingAs($admin)->from(route('users.index', ['tab' => 'telegram']))
            ->patch(route('telegram-profiles.toggle-ban', $profile));
        $ban->assertRedirect(route('users.index', ['tab' => 'telegram']));
        $ban->assertSessionHas('success', 'Доступ до бота заблоковано');
        $this->assertNotNull($profile->refresh()->banned_at);
        $this->assertTrue($profile->isBanned());

        $unban = $this->actingAs($admin)->patch(route('telegram-profiles.toggle-ban', $profile));
        $unban->assertSessionHas('success', 'Доступ до бота відновлено');
        $this->assertNull($profile->refresh()->banned_at);
    }

    public function test_cannot_ban_telegram_profile_linked_to_admin(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeUser('admin', ['telegram_id' => 111001]);
        $profile = $this->makeTelegramProfile(111001);

        $response = $this->actingAs($admin)->from(route('users.index', ['tab' => 'telegram']))
            ->patch(route('telegram-profiles.toggle-ban', $profile));

        $response->assertRedirect(route('users.index', ['tab' => 'telegram']));
        $response->assertSessionHas('error');
        $this->assertNull($profile->refresh()->banned_at);
    }

    public function test_already_banned_profile_linked_to_admin_can_be_unbanned(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeUser('admin', ['telegram_id' => 111001]);
        $profile = $this->makeTelegramProfile(111001, ['banned_at' => now()]);

        $this->actingAs($admin)->patch(route('telegram-profiles.toggle-ban', $profile))->assertSessionHas('success');

        $this->assertNull($profile->refresh()->banned_at);
    }
}
