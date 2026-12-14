<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_work_logs_index(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $response = $this->actingAs($admin)->get(route('work-logs.index'));

        $response->assertOk();
        $response->assertViewIs('work-logs.index');
    }

    public function test_director_can_view_work_logs_index(): void
    {
        $director = User::factory()->create(['role' => 'director', 'is_active' => true]);

        $response = $this->actingAs($director)->get(route('work-logs.index'));

        $response->assertOk();
    }

    public function test_admin_can_create_work_log(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $branch = Branch::factory()->create();

        $data = [
            'work_type' => 'manual',
            'description' => 'Test work log entry',
            'branch_id' => $branch->id,
            'room_number' => '101',
            'performed_at' => today()->toDateString(),
            'notes' => 'Test notes',
        ];

        $response = $this->actingAs($admin)->post(route('work-logs.store'), $data);

        $response->assertRedirect(route('work-logs.index'));
        $this->assertDatabaseHas('work_logs', [
            'work_type' => 'manual',
            'description' => 'Test work log entry',
            'user_id' => $admin->id,
        ]);
    }

    public function test_director_cannot_create_work_log(): void
    {
        $director = User::factory()->create(['role' => 'director', 'is_active' => true]);
        $branch = Branch::factory()->create();

        $data = [
            'work_type' => 'manual',
            'description' => 'Test work log entry',
            'branch_id' => $branch->id,
            'room_number' => '101',
            'performed_at' => today()->toDateString(),
        ];

        $response = $this->actingAs($director)->post(route('work-logs.store'), $data);

        $response->assertForbidden();
    }

    public function test_work_log_requires_description(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $branch = Branch::factory()->create();

        $data = [
            'work_type' => 'manual',
            'description' => '',
            'branch_id' => $branch->id,
            'room_number' => '101',
            'performed_at' => today()->toDateString(),
        ];

        $response = $this->actingAs($admin)->post(route('work-logs.store'), $data);

        $response->assertSessionHasErrors(['description']);
    }

    public function test_can_view_work_log_details(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $workLog = WorkLog::factory()->create();

        $response = $this->actingAs($admin)->get(route('work-logs.show', $workLog));

        $response->assertOk();
        $response->assertSee($workLog->description);
    }

    public function test_admin_can_delete_work_log(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $workLog = WorkLog::factory()->create();

        $response = $this->actingAs($admin)->delete(route('work-logs.destroy', $workLog));

        $response->assertRedirect(route('work-logs.index'));
        $this->assertDatabaseMissing('work_logs', ['id' => $workLog->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeBotEntry(User $author, array $attributes = []): WorkLog
    {
        return WorkLog::factory()->create(array_merge([
            'work_type' => 'manual',
            'description' => 'Запис з бота',
            'branch_id' => null,
            'room_number' => null,
            'user_id' => $author->id,
            'status' => WorkLog::STATUS_IN_PROGRESS,
            'completed_at' => null,
            'source' => 'telegram',
            'notes' => null,
        ], $attributes));
    }

    public function test_create_form_offers_status_choice(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $response = $this->actingAs($admin)->get(route('work-logs.create'));

        $response->assertOk();
        $response->assertSee('name="status"', false);
        $response->assertSee('В процесі');
    }

    public function test_created_work_log_defaults_to_done_from_web(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $branch = Branch::factory()->create();

        $this->actingAs($admin)->post(route('work-logs.store'), [
            'work_type' => 'manual',
            'description' => 'Без статусу',
            'branch_id' => $branch->id,
            'room_number' => '101',
            'performed_at' => today()->toDateString(),
        ])->assertRedirect(route('work-logs.index'));

        $workLog = WorkLog::where('description', 'Без статусу')->firstOrFail();
        $this->assertSame(WorkLog::STATUS_DONE, $workLog->status);
        $this->assertNotNull($workLog->completed_at);
        $this->assertSame('web', $workLog->source);
    }

    public function test_admin_can_create_work_log_in_progress(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $branch = Branch::factory()->create();

        $this->actingAs($admin)->post(route('work-logs.store'), [
            'work_type' => 'manual',
            'description' => 'Ще роблю',
            'branch_id' => $branch->id,
            'room_number' => '101',
            'performed_at' => today()->toDateString(),
            'status' => 'in_progress',
        ])->assertRedirect(route('work-logs.index'));

        $workLog = WorkLog::where('description', 'Ще роблю')->firstOrFail();
        $this->assertTrue($workLog->isInProgress());
        $this->assertNull($workLog->completed_at);
    }

    public function test_store_rejects_unknown_status_and_still_requires_branch_and_room(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $response = $this->actingAs($admin)->post(route('work-logs.store'), [
            'work_type' => 'manual',
            'description' => 'Опис',
            'performed_at' => today()->toDateString(),
            'status' => 'paused',
        ]);

        $response->assertSessionHasErrors(['status', 'branch_id', 'room_number']);
        $this->assertDatabaseCount('work_logs', 0);
    }

    public function test_index_filters_by_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->makeBotEntry($admin, ['description' => 'Робота триває']);
        $this->makeBotEntry($admin, ['description' => 'Робота завершена', 'status' => WorkLog::STATUS_DONE, 'completed_at' => now()]);

        $inProgress = $this->actingAs($admin)->get(route('work-logs.index', ['status' => 'in_progress']));
        $inProgress->assertOk();
        $inProgress->assertSee('Робота триває');
        $inProgress->assertDontSee('Робота завершена');

        $done = $this->actingAs($admin)->get(route('work-logs.index', ['status' => 'done']));
        $done->assertSee('Робота завершена');
        $done->assertDontSee('Робота триває');

        $unknown = $this->actingAs($admin)->get(route('work-logs.index', ['status' => 'bogus']));
        $unknown->assertOk();
        $unknown->assertSee('Робота триває');
        $unknown->assertSee('Робота завершена');
    }

    public function test_index_filters_by_author_and_lists_only_authors_with_work_logs(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Автор Перший']);
        $otherAdmin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Автор Другий']);
        $silentAdmin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Без Записів']);
        $this->makeBotEntry($admin, ['description' => 'Запис першого']);
        $this->makeBotEntry($otherAdmin, ['description' => 'Запис другого']);

        $response = $this->actingAs($admin)->get(route('work-logs.index', ['user_id' => $otherAdmin->id]));

        $response->assertOk();
        $response->assertSee('Запис другого');
        $response->assertDontSee('Запис першого');
        $this->assertEqualsCanonicalizing(
            [$admin->id, $otherAdmin->id],
            $response->viewData('authors')->pluck('id')->all()
        );
        $this->assertNotContains($silentAdmin->id, $response->viewData('authors')->pluck('id')->all());
    }

    public function test_index_renders_bot_entries_without_branch_and_room(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $director = User::factory()->create(['role' => 'director', 'is_active' => true]);
        $workLog = $this->makeBotEntry($admin);

        $adminResponse = $this->actingAs($admin)->get(route('work-logs.index'));
        $adminResponse->assertOk();
        $adminResponse->assertSee('Запис з бота');
        $adminResponse->assertSee('В процесі');
        $adminResponse->assertSee('Telegram');
        $adminResponse->assertSee(route('work-logs.complete', $workLog), false);

        $directorResponse = $this->actingAs($director)->get(route('work-logs.index'));
        $directorResponse->assertOk();
        $directorResponse->assertDontSee(route('work-logs.complete', $workLog), false);
    }

    public function test_show_and_edit_render_bot_entry_without_branch_and_room(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $workLog = $this->makeBotEntry($admin);

        $show = $this->actingAs($admin)->get(route('work-logs.show', $workLog));
        $show->assertOk();
        $show->assertSee('В процесі');
        $show->assertSee('Завершити');

        $this->actingAs($admin)->get(route('work-logs.edit', $workLog))->assertOk();
    }

    public function test_show_json_contains_status_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $workLog = $this->makeBotEntry($admin);

        $response = $this->actingAs($admin)->getJson(route('work-logs.show', $workLog));

        $response->assertOk();
        $response->assertJson([
            'status' => 'in_progress',
            'status_label' => 'В процесі',
            'source' => 'telegram',
            'is_in_progress' => true,
            'complete_url' => route('work-logs.complete', $workLog),
            'branch_name' => '-',
            'room_number' => '-',
        ]);
    }

    public function test_admin_can_complete_in_progress_work_log(): void
    {
        $author = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $workLog = $this->makeBotEntry($author);

        $response = $this->actingAs($admin)
            ->from(route('work-logs.index'))
            ->patch(route('work-logs.complete', $workLog));

        $response->assertRedirect(route('work-logs.index'));
        $response->assertSessionHas('success');

        $workLog->refresh();
        $this->assertSame(WorkLog::STATUS_DONE, $workLog->status);
        $this->assertNotNull($workLog->completed_at);
        $this->assertSame($author->id, $workLog->user_id);
    }

    public function test_completing_already_done_work_log_keeps_completed_at(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $completedAt = now()->subDays(3)->startOfSecond();
        $workLog = $this->makeBotEntry($admin, ['status' => WorkLog::STATUS_DONE, 'completed_at' => $completedAt]);

        $response = $this->actingAs($admin)
            ->from(route('work-logs.index'))
            ->patch(route('work-logs.complete', $workLog));

        $response->assertRedirect(route('work-logs.index'));
        $response->assertSessionHas('error');
        $this->assertTrue($completedAt->equalTo($workLog->refresh()->completed_at));
    }

    public function test_director_cannot_complete_work_log(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $director = User::factory()->create(['role' => 'director', 'is_active' => true]);
        $workLog = $this->makeBotEntry($admin);

        $this->actingAs($director)->patch(route('work-logs.complete', $workLog))->assertForbidden();

        $this->assertTrue($workLog->refresh()->isInProgress());
        $this->assertNull($workLog->completed_at);
    }

    public function test_update_keeps_original_author(): void
    {
        $author = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $editor = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $branch = Branch::factory()->create();
        $workLog = $this->makeBotEntry($author);

        $response = $this->actingAs($editor)->put(route('work-logs.update', $workLog), [
            'work_type' => 'manual',
            'description' => 'Виправлений опис',
            'branch_id' => $branch->id,
            'room_number' => '12',
            'performed_at' => today()->toDateString(),
            'user_id' => $editor->id,
        ]);

        $response->assertRedirect(route('work-logs.show', $workLog));

        $workLog->refresh();
        $this->assertSame($author->id, $workLog->user_id);
        $this->assertSame('Виправлений опис', $workLog->description);
        $this->assertSame($branch->id, $workLog->branch_id);
        $this->assertSame('telegram', $workLog->source);
        $this->assertTrue($workLog->isInProgress());
    }

    public function test_bot_entry_can_be_updated_without_branch_and_room(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $workLog = $this->makeBotEntry($admin);

        $response = $this->actingAs($admin)->put(route('work-logs.update', $workLog), [
            'work_type' => 'manual',
            'description' => 'Оновлено без кабінету',
            'branch_id' => '',
            'room_number' => '',
            'performed_at' => today()->toDateString(),
            'status' => 'in_progress',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('work-logs.show', $workLog));

        $workLog->refresh();
        $this->assertSame('Оновлено без кабінету', $workLog->description);
        $this->assertNull($workLog->branch_id);
        $this->assertNull($workLog->room_number);
    }

    public function test_update_sets_and_clears_completed_at_with_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $workLog = $this->makeBotEntry($admin);
        $payload = [
            'work_type' => 'manual',
            'description' => 'Зміна статусу',
            'performed_at' => today()->toDateString(),
        ];

        $this->actingAs($admin)->put(route('work-logs.update', $workLog), $payload + ['status' => 'done'])
            ->assertSessionHasNoErrors();
        $workLog->refresh();
        $this->assertSame(WorkLog::STATUS_DONE, $workLog->status);
        $this->assertNotNull($workLog->completed_at);

        $this->actingAs($admin)->put(route('work-logs.update', $workLog), $payload + ['status' => 'in_progress'])
            ->assertSessionHasNoErrors();
        $workLog->refresh();
        $this->assertTrue($workLog->isInProgress());
        $this->assertNull($workLog->completed_at);
    }

    public function test_update_keeps_existing_completed_at_when_still_done(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $completedAt = now()->subDays(2)->startOfSecond();
        $workLog = $this->makeBotEntry($admin, ['status' => WorkLog::STATUS_DONE, 'completed_at' => $completedAt]);

        $this->actingAs($admin)->put(route('work-logs.update', $workLog), [
            'work_type' => 'manual',
            'description' => 'Той самий статус',
            'performed_at' => today()->toDateString(),
            'status' => 'done',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($completedAt->equalTo($workLog->refresh()->completed_at));
    }

    public function test_update_rejects_unknown_status_and_director_cannot_update(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $director = User::factory()->create(['role' => 'director', 'is_active' => true]);
        $workLog = $this->makeBotEntry($admin);
        $payload = [
            'work_type' => 'manual',
            'description' => 'Спроба',
            'performed_at' => today()->toDateString(),
        ];

        $this->actingAs($admin)->put(route('work-logs.update', $workLog), $payload + ['status' => 'paused'])
            ->assertSessionHasErrors(['status']);
        $this->actingAs($director)->put(route('work-logs.update', $workLog), $payload)->assertForbidden();

        $this->assertSame('Запис з бота', $workLog->refresh()->description);
    }
}
