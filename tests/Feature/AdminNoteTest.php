<?php

namespace Tests\Feature;

use App\Models\AdminNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNoteTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin-notes.index'))->assertRedirect(route('login'));
    }

    public function test_admin_sees_own_personal_and_shared_notes_on_mine_tab(): void
    {
        $admin = $this->makeUser('admin');
        $otherAdmin = $this->makeUser('admin');

        AdminNote::factory()->personal()->create(['user_id' => $admin->id, 'body' => 'Моя особиста нотатка']);
        AdminNote::factory()->shared()->create(['user_id' => $admin->id, 'body' => 'Моя спільна нотатка']);
        AdminNote::factory()->personal()->create(['user_id' => $otherAdmin->id, 'body' => 'Чужа особиста нотатка']);
        AdminNote::factory()->shared()->create(['user_id' => $otherAdmin->id, 'body' => 'Чужа спільна нотатка']);

        $response = $this->actingAs($admin)->get(route('admin-notes.index'));

        $response->assertOk();
        $response->assertViewIs('admin-notes.index');
        $response->assertViewHas('tab', 'mine');
        $response->assertSee('Моя особиста нотатка');
        $response->assertSee('Моя спільна нотатка');
        $response->assertDontSee('Чужа особиста нотатка');
        $response->assertDontSee('Чужа спільна нотатка');
    }

    public function test_admin_sees_all_shared_notes_on_shared_tab_but_never_foreign_personal_ones(): void
    {
        $admin = $this->makeUser('admin');
        $otherAdmin = $this->makeUser('admin');

        AdminNote::factory()->personal()->create(['user_id' => $admin->id, 'body' => 'Моя особиста нотатка']);
        AdminNote::factory()->shared()->create(['user_id' => $admin->id, 'body' => 'Моя спільна нотатка']);
        AdminNote::factory()->personal()->create(['user_id' => $otherAdmin->id, 'body' => 'Чужа особиста нотатка']);
        AdminNote::factory()->shared()->create(['user_id' => $otherAdmin->id, 'body' => 'Чужа спільна нотатка']);

        $response = $this->actingAs($admin)->get(route('admin-notes.index', ['tab' => 'shared']));

        $response->assertOk();
        $response->assertViewHas('tab', 'shared');
        $response->assertSee('Моя спільна нотатка');
        $response->assertSee('Чужа спільна нотатка');
        $response->assertDontSee('Моя особиста нотатка');
        $response->assertDontSee('Чужа особиста нотатка');
    }

    public function test_admin_gets_edit_controls_only_for_own_notes(): void
    {
        $admin = $this->makeUser('admin');
        $otherAdmin = $this->makeUser('admin');

        $own = AdminNote::factory()->shared()->create(['user_id' => $admin->id]);
        $foreign = AdminNote::factory()->shared()->create(['user_id' => $otherAdmin->id]);

        $response = $this->actingAs($admin)->get(route('admin-notes.index', ['tab' => 'shared']));

        $response->assertSee(route('admin-notes.update', $own), false);
        $response->assertDontSee(route('admin-notes.update', $foreign), false);
    }

    public function test_director_sees_only_shared_notes_without_forms(): void
    {
        $director = $this->makeUser('director');
        $admin = $this->makeUser('admin');

        $shared = AdminNote::factory()->shared()->create(['user_id' => $admin->id, 'body' => 'Спільна для директора']);
        AdminNote::factory()->personal()->create(['user_id' => $admin->id, 'body' => 'Прихована особиста']);

        foreach ([[], ['tab' => 'mine'], ['tab' => 'shared']] as $parameters) {
            $response = $this->actingAs($director)->get(route('admin-notes.index', $parameters));

            $response->assertOk();
            $response->assertViewHas('tab', 'shared');
            $response->assertSee('Спільна для директора');
            $response->assertDontSee('Прихована особиста');
            $response->assertDontSee('Додати нотатку');
            $response->assertDontSee(route('admin-notes.update', $shared), false);
        }
    }

    public function test_warehouse_keeper_cannot_access_notes(): void
    {
        $keeper = $this->makeUser('warehouse_keeper');
        $note = AdminNote::factory()->shared()->create();

        $this->actingAs($keeper)->get(route('admin-notes.index'))->assertForbidden();
        $this->actingAs($keeper)->post(route('admin-notes.store'), ['body' => 'x', 'visibility' => 'shared'])->assertForbidden();
        $this->actingAs($keeper)->patch(route('admin-notes.update', $note), ['body' => 'x', 'visibility' => 'shared'])->assertForbidden();
        $this->actingAs($keeper)->delete(route('admin-notes.destroy', $note))->assertForbidden();
    }

    public function test_director_cannot_create_update_or_delete_notes(): void
    {
        $director = $this->makeUser('director');
        $note = AdminNote::factory()->shared()->create(['body' => 'Оригінал']);

        $this->actingAs($director)->post(route('admin-notes.store'), ['body' => 'x', 'visibility' => 'shared'])->assertForbidden();
        $this->actingAs($director)->patch(route('admin-notes.update', $note), ['body' => 'x', 'visibility' => 'shared'])->assertForbidden();
        $this->actingAs($director)->delete(route('admin-notes.destroy', $note))->assertForbidden();

        $this->assertDatabaseCount('admin_notes', 1);
        $this->assertDatabaseHas('admin_notes', ['id' => $note->id, 'body' => 'Оригінал']);
    }

    public function test_search_filters_notes_by_text(): void
    {
        $admin = $this->makeUser('admin');
        AdminNote::factory()->create(['user_id' => $admin->id, 'body' => 'Купити тонер для принтера']);
        AdminNote::factory()->create(['user_id' => $admin->id, 'body' => 'Перевірити роутер']);

        $response = $this->actingAs($admin)->get(route('admin-notes.index', ['search' => 'тонер']));

        $response->assertOk();
        $response->assertSee('Купити тонер для принтера');
        $response->assertDontSee('Перевірити роутер');
    }

    public function test_notes_are_paginated(): void
    {
        $admin = $this->makeUser('admin');
        AdminNote::factory()->count(25)->create(['user_id' => $admin->id]);

        $response = $this->actingAs($admin)->get(route('admin-notes.index'));

        $response->assertOk();
        $this->assertCount(20, $response->viewData('notes'));
        $this->assertSame(25, $response->viewData('notes')->total());
    }

    public function test_note_body_is_escaped_and_telegram_badge_is_shown(): void
    {
        $admin = $this->makeUser('admin');
        AdminNote::factory()->fromTelegram()->create([
            'user_id' => $admin->id,
            'body' => "<script>alert('xss')</script>\nдругий рядок",
        ]);

        $response = $this->actingAs($admin)->get(route('admin-notes.index'));

        $response->assertOk();
        $response->assertDontSee("<script>alert('xss')</script>", false);
        $response->assertSee("<script>alert('xss')</script>");
        $response->assertSee('Telegram');
    }

    public function test_admin_can_create_personal_note_from_web(): void
    {
        $admin = $this->makeUser('admin');

        $response = $this->actingAs($admin)
            ->from(route('admin-notes.index'))
            ->post(route('admin-notes.store'), ['body' => 'Нова нотатка', 'visibility' => 'personal']);

        $response->assertRedirect(route('admin-notes.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('admin_notes', [
            'user_id' => $admin->id,
            'body' => 'Нова нотатка',
            'visibility' => 'personal',
            'source' => 'web',
        ]);
    }

    public function test_admin_can_create_shared_note_and_cannot_spoof_author_or_source(): void
    {
        $admin = $this->makeUser('admin');
        $otherAdmin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('admin-notes.store'), [
            'body' => 'Спільна нотатка',
            'visibility' => 'shared',
            'user_id' => $otherAdmin->id,
            'source' => 'telegram',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('admin_notes', [
            'user_id' => $admin->id,
            'body' => 'Спільна нотатка',
            'visibility' => 'shared',
            'source' => 'web',
        ]);
    }

    public function test_store_validation(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('admin-notes.store'), ['body' => '', 'visibility' => 'personal'])
            ->assertSessionHasErrors(['body' => 'Введіть текст нотатки']);

        $this->actingAs($admin)->post(route('admin-notes.store'), ['body' => str_repeat('а', 4001), 'visibility' => 'personal'])
            ->assertSessionHasErrors(['body']);

        $this->actingAs($admin)->post(route('admin-notes.store'), ['body' => 'Текст', 'visibility' => 'public'])
            ->assertSessionHasErrors(['visibility' => 'Невірна видимість нотатки']);

        $this->actingAs($admin)->post(route('admin-notes.store'), ['body' => 'Текст'])
            ->assertSessionHasErrors(['visibility']);

        $this->assertDatabaseCount('admin_notes', 0);
    }

    public function test_body_of_exactly_4000_characters_is_accepted(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('admin-notes.store'), ['body' => str_repeat('а', 4000), 'visibility' => 'personal'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('admin_notes', 1);
    }

    public function test_author_can_update_body_and_visibility(): void
    {
        $admin = $this->makeUser('admin');
        $note = AdminNote::factory()->personal()->fromTelegram()->create(['user_id' => $admin->id, 'body' => 'Стара']);

        $response = $this->actingAs($admin)
            ->from(route('admin-notes.index'))
            ->patch(route('admin-notes.update', $note), ['body' => 'Оновлена', 'visibility' => 'shared']);

        $response->assertRedirect(route('admin-notes.index'));
        $this->assertDatabaseHas('admin_notes', [
            'id' => $note->id,
            'user_id' => $admin->id,
            'body' => 'Оновлена',
            'visibility' => 'shared',
            'source' => 'telegram',
        ]);
    }

    public function test_update_validation(): void
    {
        $admin = $this->makeUser('admin');
        $note = AdminNote::factory()->personal()->create(['user_id' => $admin->id, 'body' => 'Стара']);

        $this->actingAs($admin)->patch(route('admin-notes.update', $note), ['body' => '', 'visibility' => 'wrong'])
            ->assertSessionHasErrors(['body', 'visibility']);

        $this->assertDatabaseHas('admin_notes', ['id' => $note->id, 'body' => 'Стара', 'visibility' => 'personal']);
    }

    public function test_other_admin_cannot_update_note_even_if_shared(): void
    {
        $author = $this->makeUser('admin');
        $otherAdmin = $this->makeUser('admin');
        $shared = AdminNote::factory()->shared()->create(['user_id' => $author->id, 'body' => 'Спільна']);
        $personal = AdminNote::factory()->personal()->create(['user_id' => $author->id, 'body' => 'Особиста']);

        $this->actingAs($otherAdmin)->patch(route('admin-notes.update', $shared), ['body' => 'Зламано', 'visibility' => 'personal'])->assertForbidden();
        $this->actingAs($otherAdmin)->patch(route('admin-notes.update', $personal), ['body' => 'Зламано', 'visibility' => 'shared'])->assertForbidden();

        $this->assertDatabaseHas('admin_notes', ['id' => $shared->id, 'body' => 'Спільна', 'visibility' => 'shared']);
        $this->assertDatabaseHas('admin_notes', ['id' => $personal->id, 'body' => 'Особиста', 'visibility' => 'personal']);
    }

    public function test_author_can_delete_note(): void
    {
        $admin = $this->makeUser('admin');
        $note = AdminNote::factory()->create(['user_id' => $admin->id]);

        $response = $this->actingAs($admin)
            ->from(route('admin-notes.index'))
            ->delete(route('admin-notes.destroy', $note));

        $response->assertRedirect(route('admin-notes.index'));
        $this->assertDatabaseMissing('admin_notes', ['id' => $note->id]);
    }

    public function test_other_admin_cannot_delete_note(): void
    {
        $author = $this->makeUser('admin');
        $otherAdmin = $this->makeUser('admin');
        $note = AdminNote::factory()->shared()->create(['user_id' => $author->id]);

        $this->actingAs($otherAdmin)->delete(route('admin-notes.destroy', $note))->assertForbidden();

        $this->assertDatabaseHas('admin_notes', ['id' => $note->id]);
    }

    public function test_deactivated_admin_cannot_access_notes(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => false]);

        $response = $this->actingAs($admin)->get(route('admin-notes.index'));

        $this->assertNotSame(200, $response->getStatusCode());
    }
}
