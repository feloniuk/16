<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\TelegramProfile;
use App\Models\User;
use App\Models\WorkLog;
use App\Services\Telegram\CallbackHandler;
use App\Services\Telegram\Handlers\WorkJournalHandler;
use App\Services\Telegram\KeyboardService;
use App\Services\Telegram\MessageHandler;
use App\Services\Telegram\StateManager;
use App\Services\Telegram\TelegramProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TelegramWorkJournalTest extends TestCase
{
    use RefreshDatabase;

    private int $nextMessageId = 100;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
    }

    private function admin(int $telegramId, string $name = 'Олена Адмін'): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => $telegramId, 'name' => $name]);
    }

    private function pressButton(int $userId, string $data): void
    {
        app(CallbackHandler::class)->handle([
            'id' => 'cb-'.$data,
            'from' => ['id' => $userId, 'username' => 'tester'],
            'message' => ['chat' => ['id' => $userId], 'message_id' => $this->nextMessageId++],
            'data' => $data,
        ]);
    }

    private function sendText(int $userId, string $text): void
    {
        app(MessageHandler::class)->handle([
            'chat' => ['id' => $userId],
            'from' => ['id' => $userId, 'username' => 'tester'],
            'text' => $text,
        ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function sentPayloads(): Collection
    {
        return Http::recorded()
            ->map(fn (array $pair) => $pair[0]->data())
            ->filter(fn (array $body) => isset($body['text']) && isset($body['chat_id']))
            ->values();
    }

    private function lastPayload(): array
    {
        return $this->sentPayloads()->last() ?? [];
    }

    /**
     * @return list<string>
     */
    private function callbacksOf(array $payload): array
    {
        return collect($payload['reply_markup']['inline_keyboard'] ?? [])->flatten(1)->pluck('callback_data')->all();
    }

    private function assertSentText(string $needle): void
    {
        $this->assertTrue(
            $this->sentPayloads()->contains(fn (array $body) => str_contains($body['text'], $needle)),
            "No Telegram message containing [{$needle}] was sent."
        );
    }

    private function assertNothingSentContaining(string $needle): void
    {
        $this->assertFalse(
            $this->sentPayloads()->contains(fn (array $body) => str_contains($body['text'], $needle)),
            "A Telegram message containing [{$needle}] was sent."
        );
    }

    private function stateOf(int $userId): ?string
    {
        return app(StateManager::class)->getUserState($userId)['state'] ?? null;
    }

    // === Entry points visibility ===

    public function test_admin_panel_menu_shows_journal_and_notes_buttons_for_crm_admin(): void
    {
        $this->admin(701);

        $this->pressButton(701, 'adminpanel_menu');

        $callbacks = $this->callbacksOf($this->lastPayload());
        $this->assertContains('worklog_new', $callbacks);
        $this->assertContains('worklog_open', $callbacks);
        $this->assertContains('worklog_today', $callbacks);
        $this->assertContains('note_menu', $callbacks);
        $this->assertContains('adminpanel_repairs', $callbacks);
    }

    public function test_admin_command_shows_journal_buttons_for_crm_admin(): void
    {
        $this->admin(702);

        $this->sendText(702, '/admin');

        $this->assertContains('worklog_new', $this->callbacksOf($this->lastPayload()));
    }

    public function test_admin_panel_menu_hides_journal_buttons_for_director(): void
    {
        User::factory()->create(['role' => 'director', 'telegram_id' => 703]);

        $this->pressButton(703, 'adminpanel_menu');
        $this->sendText(703, '/admin');

        $this->assertCount(2, $this->sentPayloads());
        foreach ($this->sentPayloads() as $payload) {
            $callbacks = $this->callbacksOf($payload);
            $this->assertContains('adminpanel_repairs', $callbacks);
            $this->assertEmpty(array_filter($callbacks, fn (string $data) => str_starts_with($data, 'worklog_') || str_starts_with($data, 'note_')));
        }
    }

    public function test_admin_panel_menu_hides_journal_buttons_for_deactivated_admin(): void
    {
        User::factory()->create(['role' => 'admin', 'is_active' => false, 'telegram_id' => 704]);

        $this->pressButton(704, 'adminpanel_menu');

        $callbacks = $this->callbacksOf($this->lastPayload());
        $this->assertNotContains('worklog_new', $callbacks);
        $this->assertNotContains('note_menu', $callbacks);
    }

    public function test_default_admin_panel_keyboard_has_no_journal_buttons(): void
    {
        $callbacks = $this->callbacksOf(['reply_markup' => app(KeyboardService::class)->getAdminPanelMenuKeyboard()]);

        $this->assertSame(['adminpanel_repairs', 'adminpanel_cartridges', 'adminpanel_stats', 'main_menu'], $callbacks);
    }

    // === Happy paths ===

    public function test_doing_flow_creates_open_entry_that_appears_in_open_list_and_can_be_completed(): void
    {
        $admin = $this->admin(710);

        $this->pressButton(710, 'worklog_new');
        $this->assertSame(['worklog_start:doing', 'worklog_start:done', 'adminpanel_menu'], $this->callbacksOf($this->lastPayload()));

        $this->pressButton(710, 'worklog_start:doing');
        $this->assertSame(WorkJournalHandler::STATE_AWAITING_TEXT, $this->stateOf(710));

        $this->sendText(710, 'Налаштовую принтер у реєстратурі');

        $log = WorkLog::query()->sole();
        $this->assertSame('manual', $log->work_type);
        $this->assertSame('Налаштовую принтер у реєстратурі', $log->description);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('telegram', $log->source);
        $this->assertSame(WorkLog::STATUS_IN_PROGRESS, $log->status);
        $this->assertNull($log->completed_at);
        $this->assertTrue($log->performed_at->isToday());
        $this->assertNull($log->branch_id);
        $this->assertNull($this->stateOf(710));

        $confirmation = $this->lastPayload();
        $this->assertStringContainsString('в процесі', $confirmation['text']);
        $this->assertContains("worklog_place:{$log->id}", $this->callbacksOf($confirmation));
        $this->assertContains("worklog_note:{$log->id}", $this->callbacksOf($confirmation));
        $this->assertContains("worklog_complete:{$log->id}", $this->callbacksOf($confirmation));

        $this->pressButton(710, 'worklog_open');
        $openList = $this->lastPayload();
        $this->assertStringContainsString('Налаштовую принтер у реєстратурі', $openList['text']);
        $this->assertContains("worklog_complete:{$log->id}:list", $this->callbacksOf($openList));

        $this->pressButton(710, "worklog_complete:{$log->id}:list");

        $log->refresh();
        $this->assertSame(WorkLog::STATUS_DONE, $log->status);
        $this->assertNotNull($log->completed_at);
        $afterComplete = $this->lastPayload();
        $this->assertStringContainsString("Роботу #{$log->id} завершено", $afterComplete['text']);
        $this->assertNotContains("worklog_complete:{$log->id}:list", $this->callbacksOf($afterComplete));
    }

    public function test_done_flow_creates_finished_entry_without_complete_button(): void
    {
        $this->admin(711);

        $this->pressButton(711, 'worklog_start:done');
        $this->sendText(711, 'Замінив картридж у кабінеті 5');

        $log = WorkLog::query()->sole();
        $this->assertSame(WorkLog::STATUS_DONE, $log->status);
        $this->assertNotNull($log->completed_at);
        $this->assertSame('telegram', $log->source);
        $this->assertNotContains("worklog_complete:{$log->id}", $this->callbacksOf($this->lastPayload()));
        $this->assertSame(0, WorkLog::query()->inProgress()->count());
    }

    public function test_complete_from_confirmation_card_marks_entry_done(): void
    {
        $this->admin(712);
        $this->sendText(712, '/doing Оновлюю сервер');
        $log = WorkLog::query()->sole();

        $this->pressButton(712, "worklog_complete:{$log->id}");

        $this->assertSame(WorkLog::STATUS_DONE, $log->fresh()->status);
        $this->assertNotContains("worklog_complete:{$log->id}", $this->callbacksOf($this->lastPayload()));
    }

    public function test_done_command_with_text_saves_finished_entry_immediately(): void
    {
        $admin = $this->admin(713);

        $this->sendText(713, '/done Полагодив мережу в бухгалтерії');

        $log = WorkLog::query()->sole();
        $this->assertSame('Полагодив мережу в бухгалтерії', $log->description);
        $this->assertSame(WorkLog::STATUS_DONE, $log->status);
        $this->assertNotNull($log->completed_at);
        $this->assertSame('telegram', $log->source);
        $this->assertSame('manual', $log->work_type);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertNull($this->stateOf(713));
    }

    public function test_doing_command_with_text_saves_in_progress_entry_immediately(): void
    {
        $this->admin(714);

        $this->sendText(714, "/doing   Переношу комп'ютер\nу кабінет 12");

        $log = WorkLog::query()->sole();
        $this->assertSame("Переношу комп'ютер\nу кабінет 12", $log->description);
        $this->assertSame(WorkLog::STATUS_IN_PROGRESS, $log->status);
        $this->assertNull($log->completed_at);
    }

    public function test_commands_accept_bot_name_suffix(): void
    {
        $this->admin(715);

        $this->sendText(715, '/done@clinic_it_bot Перевірив резервні копії');
        $this->sendText(715, '/help@clinic_it_bot');

        $this->assertSame('Перевірив резервні копії', WorkLog::query()->sole()->description);
        $this->assertSentText('Довідка');
    }

    public function test_done_and_doing_commands_without_text_start_the_flow(): void
    {
        $this->admin(716);

        $this->sendText(716, '/doing');
        $this->assertSame(WorkJournalHandler::STATE_AWAITING_TEXT, $this->stateOf(716));
        $this->sendText(716, 'Діагностую ноутбук');

        $this->sendText(716, '/done');
        $this->assertSame(WorkJournalHandler::STATE_AWAITING_TEXT, $this->stateOf(716));
        $this->sendText(716, 'Встановив антивірус');

        $this->assertSame(WorkLog::STATUS_IN_PROGRESS, WorkLog::query()->where('description', 'Діагностую ноутбук')->sole()->status);
        $this->assertSame(WorkLog::STATUS_DONE, WorkLog::query()->where('description', 'Встановив антивірус')->sole()->status);
    }

    public function test_branch_and_room_can_be_attached_after_saving(): void
    {
        $this->admin(717);
        $branch = Branch::factory()->create(['name' => 'Амбулаторія №3']);
        Branch::factory()->create(['name' => 'Закрита філія', 'is_active' => false]);

        $this->sendText(717, '/done Замінив блок живлення');
        $log = WorkLog::query()->sole();

        $this->pressButton(717, "worklog_place:{$log->id}");
        $branchChoice = $this->lastPayload();
        $this->assertContains("worklog_branch:{$log->id}:{$branch->id}", $this->callbacksOf($branchChoice));
        $this->assertCount(2, $this->callbacksOf($branchChoice));

        $this->pressButton(717, "worklog_branch:{$log->id}:{$branch->id}");
        $this->assertSame(WorkJournalHandler::STATE_AWAITING_ROOM, $this->stateOf(717));
        $this->assertSame($branch->id, $log->fresh()->branch_id);

        $this->sendText(717, '204а');

        $log->refresh();
        $this->assertSame($branch->id, $log->branch_id);
        $this->assertSame('204а', $log->room_number);
        $this->assertSame('Замінив блок живлення', $log->description);
        $this->assertNull($this->stateOf(717));
        $this->assertStringContainsString('Амбулаторія №3, каб. 204а', $this->lastPayload()['text']);
        $this->assertSame(1, WorkLog::query()->count());
    }

    public function test_room_step_can_be_skipped_and_keeps_the_branch(): void
    {
        $this->admin(718);
        $branch = Branch::factory()->create();
        $this->sendText(718, '/done Перевірив ДБЖ');
        $log = WorkLog::query()->sole();

        $this->pressButton(718, "worklog_branch:{$log->id}:{$branch->id}");
        $this->pressButton(718, "worklog_view:{$log->id}");

        $this->assertNull($this->stateOf(718));
        $this->assertSame($branch->id, $log->fresh()->branch_id);
        $this->assertNull($log->fresh()->room_number);
    }

    public function test_too_long_room_number_is_rejected_and_state_kept(): void
    {
        $this->admin(719);
        $branch = Branch::factory()->create();
        $this->sendText(719, '/done Перевірив ДБЖ');
        $log = WorkLog::query()->sole();
        $this->pressButton(719, "worklog_branch:{$log->id}:{$branch->id}");

        $this->sendText(719, str_repeat('1', 51));

        $this->assertNull($log->fresh()->room_number);
        $this->assertSame(WorkJournalHandler::STATE_AWAITING_ROOM, $this->stateOf(719));
    }

    public function test_note_can_be_attached_after_saving(): void
    {
        $this->admin(720);
        $this->sendText(720, '/doing Чекаю на запчастину');
        $log = WorkLog::query()->sole();

        $this->pressButton(720, "worklog_note:{$log->id}");
        $this->assertSame(WorkJournalHandler::STATE_AWAITING_NOTE, $this->stateOf(720));

        $this->sendText(720, str_repeat('д', 2001));
        $this->assertNull($log->fresh()->notes);
        $this->assertSame(WorkJournalHandler::STATE_AWAITING_NOTE, $this->stateOf(720));

        $this->sendText(720, 'Постачальник обіцяв до п\'ятниці');

        $this->assertSame('Постачальник обіцяв до п\'ятниці', $log->fresh()->notes);
        $this->assertSame(WorkLog::STATUS_IN_PROGRESS, $log->fresh()->status);
        $this->assertNull($this->stateOf(720));
        $this->assertSame(1, WorkLog::query()->count());
    }

    // === Input validation ===

    public function test_empty_text_is_rejected_and_state_kept(): void
    {
        $this->admin(721);
        $this->pressButton(721, 'worklog_start:done');

        $this->sendText(721, "   \n  ");
        app(MessageHandler::class)->handle(['chat' => ['id' => 721], 'from' => ['id' => 721], 'photo' => [['file_id' => 'x']]]);

        $this->assertSame(0, WorkLog::query()->count());
        $this->assertSame(WorkJournalHandler::STATE_AWAITING_TEXT, $this->stateOf(721));
        $this->assertSentText('текст порожній');

        $this->sendText(721, 'Тепер нормальний текст');
        $this->assertSame('Тепер нормальний текст', WorkLog::query()->sole()->description);
    }

    public function test_too_long_text_is_rejected_and_state_kept(): void
    {
        $this->admin(722);
        $this->pressButton(722, 'worklog_start:doing');

        $this->sendText(722, str_repeat('ж', 1001));

        $this->assertSame(0, WorkLog::query()->count());
        $this->assertSame(WorkJournalHandler::STATE_AWAITING_TEXT, $this->stateOf(722));
        $this->assertSentText('1001 символів, максимум 1000');

        $this->sendText(722, str_repeat('ж', 1000));
        $this->assertSame(WorkLog::STATUS_IN_PROGRESS, WorkLog::query()->sole()->status);
    }

    public function test_too_long_text_in_quick_command_is_rejected(): void
    {
        $this->admin(723);

        $this->sendText(723, '/done '.str_repeat('ж', 1001));

        $this->assertSame(0, WorkLog::query()->count());
        $this->assertSentText('максимум 1000');
    }

    public function test_html_in_description_is_escaped_in_messages_and_stored_raw(): void
    {
        $this->admin(724, 'Імя <i>курсив</i>');
        $raw = '<b>жирний</b> & <script>alert(1)</script> a < b';

        $this->sendText(724, '/doing '.$raw);

        $this->assertSame($raw, WorkLog::query()->sole()->description);

        $escaped = '&lt;b&gt;жирний&lt;/b&gt; &amp; &lt;script&gt;alert(1)&lt;/script&gt; a &lt; b';
        $confirmation = $this->lastPayload();
        $this->assertStringContainsString($escaped, $confirmation['text']);
        $this->assertStringNotContainsString('<script>', $confirmation['text']);
        $this->assertStringContainsString('Імя &lt;i&gt;курсив&lt;/i&gt;', $confirmation['text']);
        $this->assertSame('HTML', $confirmation['parse_mode'] ?? null);

        $this->pressButton(724, 'worklog_open');
        $this->assertStringContainsString($escaped, $this->lastPayload()['text']);
        $this->assertSame('HTML', $this->lastPayload()['parse_mode'] ?? null);

        $this->pressButton(724, 'worklog_today');
        $this->assertStringContainsString($escaped, $this->lastPayload()['text']);
        $this->assertStringContainsString('Імя &lt;i&gt;курсив&lt;/i&gt;', $this->lastPayload()['text']);
        $this->assertSame('HTML', $this->lastPayload()['parse_mode'] ?? null);
    }

    // === Open list / today ===

    public function test_open_list_shows_own_entries_first_then_colleagues_with_author_names(): void
    {
        $me = $this->admin(730, 'Олена');
        $colleague = $this->admin(731, 'Тарас Колега');

        $theirs = WorkLog::factory()->fromTelegram()->inProgress()->create(['user_id' => $colleague->id, 'description' => 'Робота колеги']);
        $mine = WorkLog::factory()->fromTelegram()->inProgress()->create(['user_id' => $me->id, 'description' => 'Моя робота', 'created_at' => now()->subHour()]);
        WorkLog::factory()->fromTelegram()->create(['user_id' => $me->id, 'description' => 'Давно завершена']);

        $this->pressButton(730, 'worklog_open');

        $payload = $this->lastPayload();
        $this->assertStringContainsString('Тарас Колега', $payload['text']);
        $this->assertStringNotContainsString('Давно завершена', $payload['text']);
        $this->assertLessThan(mb_strpos($payload['text'], 'Робота колеги'), mb_strpos($payload['text'], 'Моя робота'));
        $this->assertSame(
            ["worklog_complete:{$mine->id}:list", "worklog_complete:{$theirs->id}:list"],
            array_slice($this->callbacksOf($payload), 0, 2)
        );
    }

    public function test_any_crm_admin_can_complete_a_colleagues_open_entry(): void
    {
        $this->admin(732);
        $colleague = $this->admin(733);
        $log = WorkLog::factory()->fromTelegram()->inProgress()->create(['user_id' => $colleague->id]);

        $this->pressButton(732, "worklog_complete:{$log->id}:list");

        $this->assertSame(WorkLog::STATUS_DONE, $log->fresh()->status);
        $this->assertNotNull($log->fresh()->completed_at);
    }

    public function test_completing_an_already_done_entry_is_handled_gracefully(): void
    {
        $admin = $this->admin(734);
        $completedAt = now()->subDay()->startOfSecond();
        $log = WorkLog::factory()->fromTelegram()->create(['user_id' => $admin->id, 'completed_at' => $completedAt]);

        $this->pressButton(734, "worklog_complete:{$log->id}:list");
        $this->pressButton(734, "worklog_complete:{$log->id}");

        $this->assertSentText('вже завершено');
        $this->assertTrue($completedAt->equalTo($log->fresh()->completed_at));
    }

    public function test_completing_a_missing_entry_is_handled_gracefully(): void
    {
        $this->admin(735);

        $this->pressButton(735, 'worklog_complete:999999:list');
        $this->pressButton(735, 'worklog_complete:999999');
        $this->pressButton(735, 'worklog_complete:abc');
        $this->pressButton(735, 'worklog_view:999999');
        $this->pressButton(735, 'worklog_place:999999');
        $this->pressButton(735, 'worklog_note:999999');

        $this->assertSentText('Запис не знайдено');
        $this->assertNothingSentContaining('Сталася помилка');
        $this->assertNull($this->stateOf(735));
    }

    public function test_colleague_cannot_attach_place_or_note_to_someone_elses_entry(): void
    {
        $this->admin(736);
        $author = $this->admin(737);
        $branch = Branch::factory()->create();
        $log = WorkLog::factory()->fromTelegram()->inProgress()->create(['user_id' => $author->id, 'branch_id' => null, 'room_number' => null, 'notes' => null]);

        $this->pressButton(736, "worklog_place:{$log->id}");
        $this->pressButton(736, "worklog_branch:{$log->id}:{$branch->id}");
        $this->pressButton(736, "worklog_note:{$log->id}");
        $this->sendText(736, 'чужа примітка');

        $log->refresh();
        $this->assertNull($log->branch_id);
        $this->assertNull($log->notes);
        $this->assertSentText('лише його автор');
    }

    public function test_today_journal_lists_entries_of_all_admins_with_place(): void
    {
        $me = $this->admin(738, 'Олена');
        $colleague = $this->admin(739, 'Тарас Колега');
        $branch = Branch::factory()->create(['name' => 'Поліклініка']);

        WorkLog::factory()->fromTelegram()->create(['user_id' => $me->id, 'description' => 'Моя сьогоднішня', 'performed_at' => today(), 'branch_id' => $branch->id, 'room_number' => '17']);
        WorkLog::factory()->fromTelegram()->inProgress()->create(['user_id' => $colleague->id, 'description' => 'Колега сьогодні', 'performed_at' => today(), 'branch_id' => null, 'room_number' => null]);
        WorkLog::factory()->fromTelegram()->create(['user_id' => $me->id, 'description' => 'Вчорашня робота', 'performed_at' => today()->subDay()]);

        $this->pressButton(738, 'worklog_today');

        $text = $this->lastPayload()['text'];
        $this->assertStringContainsString('Моя сьогоднішня', $text);
        $this->assertStringContainsString('Поліклініка, каб. 17', $text);
        $this->assertStringContainsString('Колега сьогодні', $text);
        $this->assertStringContainsString('Тарас Колега', $text);
        $this->assertStringContainsString('⏳', $text);
        $this->assertStringContainsString('✅', $text);
        $this->assertStringNotContainsString('Вчорашня робота', $text);
    }

    public function test_long_today_journal_stays_under_telegram_message_limit(): void
    {
        $me = $this->admin(740);
        WorkLog::factory()->fromTelegram()->count(60)->create([
            'user_id' => $me->id,
            'description' => str_repeat('<&>', 300),
            'performed_at' => today(),
        ]);

        $this->sendText(740, '/today');

        $payload = $this->lastPayload();
        $this->assertLessThan(4096, mb_strlen($payload['text']));
        $this->assertStringContainsString('і ще', $payload['text']);
        $this->assertSame('HTML', $payload['parse_mode'] ?? null);
    }

    public function test_open_and_today_commands_work_for_crm_admin(): void
    {
        $me = $this->admin(741);
        WorkLog::factory()->fromTelegram()->inProgress()->create(['user_id' => $me->id, 'description' => 'Відкрита через команду', 'performed_at' => today()]);

        $this->sendText(741, '/open');
        $this->assertStringContainsString('Відкриті роботи', $this->lastPayload()['text']);
        $this->assertStringContainsString('Відкрита через команду', $this->lastPayload()['text']);

        $this->sendText(741, '/today');
        $this->assertStringContainsString('Журнал за сьогодні', $this->lastPayload()['text']);
        $this->assertStringContainsString('Відкрита через команду', $this->lastPayload()['text']);
    }

    // === Cancelling ===

    public function test_cancel_command_aborts_the_flow(): void
    {
        $this->admin(742);
        $this->pressButton(742, 'worklog_start:doing');

        $this->sendText(742, '/cancel');
        $this->assertNull($this->stateOf(742));

        $this->sendText(742, 'Цей текст не має стати записом');
        $this->assertSame(0, WorkLog::query()->count());
    }

    public function test_main_menu_callback_aborts_the_flow(): void
    {
        $this->admin(743);
        $this->pressButton(743, 'worklog_start:done');

        $this->pressButton(743, 'main_menu');
        $this->assertNull($this->stateOf(743));

        $this->sendText(743, 'Цей текст не має стати записом');
        $this->assertSame(0, WorkLog::query()->count());
    }

    public function test_returning_to_admin_panel_aborts_the_flow(): void
    {
        $this->admin(744);
        $this->pressButton(744, 'worklog_start:done');

        $this->pressButton(744, 'adminpanel_menu');

        $this->assertNull($this->stateOf(744));
    }

    // === Help ===

    public function test_help_shows_admin_commands_only_to_crm_admins(): void
    {
        $this->admin(745);
        User::factory()->create(['role' => 'director', 'telegram_id' => 746]);

        $this->sendText(745, '/help');
        $this->assertStringContainsString('/done', $this->lastPayload()['text']);
        $this->assertStringContainsString('/notes', $this->lastPayload()['text']);

        $this->sendText(746, '/help');
        $this->assertStringNotContainsString('/done', $this->lastPayload()['text']);
        $this->assertStringNotContainsString('/note', $this->lastPayload()['text']);

        $this->sendText(747, '/help');
        $this->assertStringNotContainsString('/doing', $this->lastPayload()['text']);
    }

    // === Access control ===

    /**
     * @return array<string, array{0: ?string, 1: bool}>
     */
    public static function nonCrmAdminProvider(): array
    {
        return [
            'director' => ['director', true],
            'warehouse keeper' => ['warehouse_keeper', true],
            'deactivated admin' => ['admin', false],
            'unlinked telegram user' => [null, true],
        ];
    }

    #[DataProvider('nonCrmAdminProvider')]
    public function test_non_crm_admins_are_refused_on_direct_callbacks(?string $role, bool $isActive): void
    {
        if ($role !== null) {
            User::factory()->create(['role' => $role, 'is_active' => $isActive, 'telegram_id' => 750]);
        }
        $author = $this->admin(751);
        $branch = Branch::factory()->create();
        $log = WorkLog::factory()->fromTelegram()->inProgress()->create([
            'user_id' => $author->id, 'description' => 'Таємна робота адміна', 'performed_at' => today(),
            'branch_id' => null, 'room_number' => null, 'notes' => null,
        ]);

        $forged = [
            'worklog_new', 'worklog_start:doing', 'worklog_start:done', 'worklog_open', 'worklog_today',
            "worklog_view:{$log->id}", "worklog_complete:{$log->id}", "worklog_complete:{$log->id}:list",
            "worklog_place:{$log->id}", "worklog_branch:{$log->id}:{$branch->id}", "worklog_note:{$log->id}",
        ];

        foreach ($forged as $index => $data) {
            $this->pressButton(750, $data);
            $this->assertCount($index + 1, $this->sentPayloads(), "Callback {$data} did not answer exactly once.");
            $this->assertSame(TelegramProfileService::CRM_ADMIN_ONLY_MESSAGE, $this->lastPayload()['text'], "Callback {$data} was not refused.");
            $this->assertNull($this->stateOf(750), "Callback {$data} left a state behind.");
        }

        $log->refresh();
        $this->assertSame(WorkLog::STATUS_IN_PROGRESS, $log->status);
        $this->assertNull($log->completed_at);
        $this->assertNull($log->branch_id);
        $this->assertSame(1, WorkLog::query()->count());
        $this->assertNothingSentContaining('Таємна робота адміна');
    }

    #[DataProvider('nonCrmAdminProvider')]
    public function test_non_crm_admins_are_refused_on_commands(?string $role, bool $isActive): void
    {
        if ($role !== null) {
            User::factory()->create(['role' => $role, 'is_active' => $isActive, 'telegram_id' => 752]);
        }
        $author = $this->admin(753);
        WorkLog::factory()->fromTelegram()->inProgress()->create(['user_id' => $author->id, 'description' => 'Таємна робота адміна', 'performed_at' => today()]);

        foreach (['/done Зробив щось', '/doing Роблю щось', '/done', '/doing', '/open', '/today', '/done@clinic_it_bot текст'] as $index => $command) {
            $this->sendText(752, $command);
            $this->assertCount($index + 1, $this->sentPayloads(), "Command {$command} did not answer exactly once.");
            $this->assertSame('❌ Недостатньо прав.', $this->lastPayload()['text'], "Command {$command} was not refused.");
            $this->assertNull($this->stateOf(752));
        }

        $this->assertSame(1, WorkLog::query()->count());
        $this->assertNothingSentContaining('Таємна робота адміна');
    }

    #[DataProvider('nonCrmAdminProvider')]
    public function test_non_crm_admins_cannot_save_through_a_leftover_state(?string $role, bool $isActive): void
    {
        if ($role !== null) {
            User::factory()->create(['role' => $role, 'is_active' => $isActive, 'telegram_id' => 754]);
        }
        $author = $this->admin(755);
        $log = WorkLog::factory()->fromTelegram()->create(['user_id' => $author->id, 'room_number' => null, 'notes' => null]);
        $states = app(StateManager::class);

        $states->setUserState(754, WorkJournalHandler::STATE_AWAITING_TEXT, ['status' => WorkLog::STATUS_DONE]);
        $this->sendText(754, 'Спроба запису');
        $this->assertNull($this->stateOf(754));

        $states->setUserState(754, WorkJournalHandler::STATE_AWAITING_ROOM, ['log_id' => $log->id]);
        $this->sendText(754, '13');

        $states->setUserState(754, WorkJournalHandler::STATE_AWAITING_NOTE, ['log_id' => $log->id]);
        $this->sendText(754, 'Спроба примітки');

        $this->assertSame(1, WorkLog::query()->count());
        $this->assertNull($log->fresh()->room_number);
        $this->assertNull($log->fresh()->notes);
        $this->assertSentText(TelegramProfileService::CRM_ADMIN_ONLY_MESSAGE);
    }

    public function test_admin_deactivated_in_the_middle_of_a_flow_cannot_finish_it(): void
    {
        $admin = $this->admin(756);
        $this->pressButton(756, 'worklog_start:done');

        $admin->update(['is_active' => false]);
        $this->sendText(756, 'Запис після деактивації');

        $this->assertSame(0, WorkLog::query()->count());
        $this->assertNull($this->stateOf(756));
    }

    // === Ban ===

    public function test_banned_profile_gets_refusal_and_nothing_is_saved(): void
    {
        $admin = $this->admin(760);
        TelegramProfile::query()->create(['telegram_user_id' => 760, 'telegram_chat_id' => 760, 'banned_at' => now()]);
        $log = WorkLog::factory()->fromTelegram()->inProgress()->create(['user_id' => $admin->id]);
        app(StateManager::class)->setUserState(760, WorkJournalHandler::STATE_AWAITING_TEXT, ['status' => WorkLog::STATUS_DONE]);

        $this->sendText(760, 'Текст від забаненого');
        $this->sendText(760, '/done Команда від забаненого');
        $this->sendText(760, '/start');
        $this->pressButton(760, 'worklog_start:done');
        $this->pressButton(760, "worklog_complete:{$log->id}:list");
        $this->pressButton(760, 'main_menu');

        $this->assertSame(1, WorkLog::query()->count());
        $this->assertSame(WorkLog::STATUS_IN_PROGRESS, $log->fresh()->status);
        $this->assertNull($this->stateOf(760));
        $this->assertCount(6, $this->sentPayloads());
        foreach ($this->sentPayloads() as $payload) {
            $this->assertSame(TelegramProfileService::BANNED_MESSAGE, $payload['text']);
            $this->assertArrayNotHasKey('reply_markup', $payload);
        }
    }

    public function test_banned_user_sharing_a_contact_stays_banned(): void
    {
        TelegramProfile::query()->create(['telegram_user_id' => 761, 'telegram_chat_id' => 761, 'banned_at' => now(), 'is_blocked' => true]);

        app(MessageHandler::class)->handle([
            'chat' => ['id' => 761],
            'from' => ['id' => 761],
            'contact' => ['phone_number' => '+380501112233'],
        ]);

        $profile = TelegramProfile::query()->where('telegram_user_id', 761)->sole();
        $this->assertTrue($profile->isBanned());
        $this->assertTrue($profile->is_blocked);
        $this->assertNull($profile->phone);
        $this->assertSame(TelegramProfileService::BANNED_MESSAGE, $this->lastPayload()['text']);
        $this->assertCount(1, $this->sentPayloads());
    }

    public function test_not_banned_profile_is_not_affected_by_ban_check(): void
    {
        $this->admin(762);
        TelegramProfile::query()->create(['telegram_user_id' => 762, 'telegram_chat_id' => 762, 'banned_at' => null]);

        $this->sendText(762, '/done Працюю як завжди');

        $this->assertSame(1, WorkLog::query()->count());
        $this->assertFalse(app(TelegramProfileService::class)->isBanned(762));
        $this->assertFalse(app(TelegramProfileService::class)->isBanned(999));
    }

    // === Access helper ===

    public function test_find_crm_admin_only_matches_active_admins_with_linked_telegram(): void
    {
        $admin = $this->admin(770);
        User::factory()->create(['role' => 'director', 'telegram_id' => 771]);
        User::factory()->create(['role' => 'admin', 'is_active' => false, 'telegram_id' => 772]);
        User::factory()->create(['role' => 'admin', 'telegram_id' => null]);

        $service = app(TelegramProfileService::class);

        $this->assertTrue($admin->is($service->findCrmAdmin(770)));
        $this->assertNull($service->findCrmAdmin(771));
        $this->assertNull($service->findCrmAdmin(772));
        $this->assertNull($service->findCrmAdmin(773));
        $this->assertTrue($service->isRecognizedAdmin(771));
    }
}
