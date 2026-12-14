<?php

namespace Tests\Feature;

use App\Models\AdminNote;
use App\Models\TelegramProfile;
use App\Models\User;
use App\Services\Telegram\CallbackHandler;
use App\Services\Telegram\Handlers\NotesHandler;
use App\Services\Telegram\MessageHandler;
use App\Services\Telegram\StateManager;
use App\Services\Telegram\TelegramProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TelegramNotesTest extends TestCase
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

    // === Menu and creation ===

    public function test_notes_menu_offers_new_personal_and_shared(): void
    {
        $this->admin(801);

        $this->pressButton(801, 'note_menu');
        $this->assertSame(['note_new', 'note_list:personal:1', 'note_list:shared:1', 'adminpanel_menu'], $this->callbacksOf($this->lastPayload()));

        $this->sendText(801, '/notes');
        $this->assertStringContainsString('Нотатки', $this->lastPayload()['text']);
        $this->assertContains('note_new', $this->callbacksOf($this->lastPayload()));
    }

    public function test_personal_note_flow_saves_personal_note(): void
    {
        $admin = $this->admin(802);

        $this->pressButton(802, 'note_new');
        $this->assertSame(['note_start:personal', 'note_start:shared', 'note_menu'], $this->callbacksOf($this->lastPayload()));

        $this->pressButton(802, 'note_start:personal');
        $this->assertSame(NotesHandler::STATE_AWAITING_TEXT, $this->stateOf(802));

        $this->sendText(802, "Пароль від Wi-Fi гостьової мережі:\nзмінити до понеділка");

        $note = AdminNote::query()->sole();
        $this->assertSame($admin->id, $note->user_id);
        $this->assertSame("Пароль від Wi-Fi гостьової мережі:\nзмінити до понеділка", $note->body);
        $this->assertSame(AdminNote::VISIBILITY_PERSONAL, $note->visibility);
        $this->assertSame('telegram', $note->source);
        $this->assertNull($this->stateOf(802));
        $this->assertStringContainsString('збережено', $this->lastPayload()['text']);
        $this->assertContains("note_view:{$note->id}", $this->callbacksOf($this->lastPayload()));
    }

    public function test_shared_note_flow_saves_shared_note(): void
    {
        $this->admin(803);

        $this->pressButton(803, 'note_start:shared');
        $this->sendText(803, 'У серверній замінили кондиціонер');

        $note = AdminNote::query()->sole();
        $this->assertSame(AdminNote::VISIBILITY_SHARED, $note->visibility);
        $this->assertSame('telegram', $note->source);
    }

    public function test_note_command_with_text_saves_personal_note_immediately(): void
    {
        $admin = $this->admin(804);

        $this->sendText(804, '/note Замовити тонер для Canon');
        $this->sendText(804, '/note@clinic_it_bot Друга нотатка');

        $this->assertSame(2, AdminNote::query()->count());
        $note = AdminNote::query()->where('body', 'Замовити тонер для Canon')->sole();
        $this->assertSame($admin->id, $note->user_id);
        $this->assertSame(AdminNote::VISIBILITY_PERSONAL, $note->visibility);
        $this->assertSame('telegram', $note->source);
        $this->assertNull($this->stateOf(804));
    }

    public function test_note_command_without_text_starts_the_flow(): void
    {
        $this->admin(805);

        $this->sendText(805, '/note');

        $this->assertSame(0, AdminNote::query()->count());
        $this->assertContains('note_start:personal', $this->callbacksOf($this->lastPayload()));
    }

    // === Validation ===

    public function test_empty_note_is_rejected_and_state_kept(): void
    {
        $this->admin(806);
        $this->pressButton(806, 'note_start:personal');

        $this->sendText(806, "  \n ");

        $this->assertSame(0, AdminNote::query()->count());
        $this->assertSame(NotesHandler::STATE_AWAITING_TEXT, $this->stateOf(806));
        $this->assertSentText('Нотатка порожня');
    }

    public function test_too_long_note_is_rejected_and_state_kept(): void
    {
        $this->admin(807);
        $this->pressButton(807, 'note_start:shared');

        $this->sendText(807, str_repeat('я', 4001));

        $this->assertSame(0, AdminNote::query()->count());
        $this->assertSame(NotesHandler::STATE_AWAITING_TEXT, $this->stateOf(807));
        $this->assertSentText('4001 символів, максимум 4000');

        $this->sendText(807, str_repeat('я', 4000));

        $note = AdminNote::query()->sole();
        $this->assertSame(4000, mb_strlen($note->body));
        $this->assertSame(AdminNote::VISIBILITY_SHARED, $note->visibility);
    }

    public function test_too_long_note_in_quick_command_is_rejected(): void
    {
        $this->admin(808);

        $this->sendText(808, '/note '.str_repeat('я', 4001));

        $this->assertSame(0, AdminNote::query()->count());
        $this->assertSentText('максимум 4000');
    }

    public function test_cancel_and_main_menu_abort_the_note_flow(): void
    {
        $this->admin(809);

        $this->pressButton(809, 'note_start:personal');
        $this->sendText(809, '/cancel');
        $this->assertNull($this->stateOf(809));
        $this->sendText(809, 'Не має стати нотаткою');

        $this->pressButton(809, 'note_start:shared');
        $this->pressButton(809, 'main_menu');
        $this->assertNull($this->stateOf(809));
        $this->sendText(809, 'Теж не має стати нотаткою');

        $this->pressButton(809, 'note_start:shared');
        $this->pressButton(809, 'note_menu');
        $this->assertNull($this->stateOf(809));

        $this->assertSame(0, AdminNote::query()->count());
    }

    // === Lists ===

    public function test_personal_list_shows_only_own_personal_notes(): void
    {
        $me = $this->admin(810);
        $colleague = $this->admin(811, 'Тарас Колега');

        $mine = AdminNote::factory()->personal()->create(['user_id' => $me->id, 'body' => 'Моя особиста нотатка']);
        $theirs = AdminNote::factory()->personal()->create(['user_id' => $colleague->id, 'body' => 'Чужа особиста таємниця']);
        AdminNote::factory()->shared()->create(['user_id' => $me->id, 'body' => 'Моя спільна нотатка']);

        $this->pressButton(810, 'note_list:personal:1');

        $payload = $this->lastPayload();
        $this->assertStringContainsString('Моя особиста нотатка', $payload['text']);
        $this->assertStringNotContainsString('Чужа особиста таємниця', $payload['text']);
        $this->assertStringNotContainsString('Моя спільна нотатка', $payload['text']);
        $this->assertContains("note_view:{$mine->id}", $this->callbacksOf($payload));
        $this->assertNotContains("note_view:{$theirs->id}", $this->callbacksOf($payload));
    }

    public function test_shared_list_shows_shared_notes_of_every_admin_with_authors(): void
    {
        $me = $this->admin(812, 'Олена');
        $colleague = $this->admin(813, 'Тарас Колега');

        $mine = AdminNote::factory()->shared()->create(['user_id' => $me->id, 'body' => 'Моя спільна нотатка']);
        $theirs = AdminNote::factory()->shared()->create(['user_id' => $colleague->id, 'body' => 'Спільна нотатка колеги']);
        AdminNote::factory()->personal()->create(['user_id' => $colleague->id, 'body' => 'Чужа особиста таємниця']);

        foreach ([812, 813] as $telegramId) {
            $this->pressButton($telegramId, 'note_list:shared:1');

            $payload = $this->lastPayload();
            $this->assertStringContainsString('Моя спільна нотатка', $payload['text']);
            $this->assertStringContainsString('Спільна нотатка колеги', $payload['text']);
            $this->assertStringContainsString('Тарас Колега', $payload['text']);
            $this->assertContains("note_view:{$mine->id}", $this->callbacksOf($payload));
            $this->assertContains("note_view:{$theirs->id}", $this->callbacksOf($payload));
        }

        $this->pressButton(812, 'note_list:shared:1');
        $this->assertStringNotContainsString('Чужа особиста таємниця', $this->lastPayload()['text']);
    }

    public function test_lists_are_paginated_five_per_page_newest_first(): void
    {
        $me = $this->admin(814);
        $notes = collect(range(1, 12))->map(fn (int $number) => AdminNote::factory()->personal()->create([
            'user_id' => $me->id,
            'body' => "Нотатка номер {$number}.",
            'created_at' => now()->subMinutes(100 - $number),
        ]));

        $this->pressButton(814, 'note_list:personal:1');
        $first = $this->lastPayload();
        $this->assertSame(
            $notes->reverse()->take(5)->map(fn (AdminNote $note) => "note_view:{$note->id}")->values()->all(),
            array_slice($this->callbacksOf($first), 0, 5)
        );
        $this->assertContains('note_list:personal:2', $this->callbacksOf($first));
        $this->assertNotContains('note_list:personal:0', $this->callbacksOf($first));
        $this->assertStringContainsString('стор. 1/3', $first['text']);

        $this->pressButton(814, 'note_list:personal:2');
        $second = $this->lastPayload();
        $this->assertContains('note_list:personal:1', $this->callbacksOf($second));
        $this->assertContains('note_list:personal:3', $this->callbacksOf($second));
        $this->assertStringContainsString('Нотатка номер 7.', $second['text']);
        $this->assertStringNotContainsString('Нотатка номер 8.', $second['text']);

        $this->pressButton(814, 'note_list:personal:3');
        $third = $this->lastPayload();
        $this->assertSame(2, count(array_filter($this->callbacksOf($third), fn (string $data) => str_starts_with($data, 'note_view:'))));
        $this->assertNotContains('note_list:personal:4', $this->callbacksOf($third));

        $this->pressButton(814, 'note_list:personal:99');
        $this->assertStringContainsString('стор. 3/3', $this->lastPayload()['text']);

        $this->pressButton(814, 'note_list:personal:-5');
        $this->assertStringContainsString('стор. 1/3', $this->lastPayload()['text']);
    }

    public function test_empty_lists_and_unknown_scope_are_handled(): void
    {
        $this->admin(815);
        $colleague = $this->admin(816);
        AdminNote::factory()->personal()->create(['user_id' => $colleague->id, 'body' => 'Чужа особиста таємниця']);

        $this->pressButton(815, 'note_list:personal:1');
        $this->assertStringContainsString('порожньо', $this->lastPayload()['text']);

        $this->pressButton(815, 'note_list:everything:1');
        $this->assertStringContainsString('порожньо', $this->lastPayload()['text']);

        $this->assertNothingSentContaining('Чужа особиста таємниця');
    }

    public function test_long_bodies_are_truncated_in_lists_and_message_stays_under_limit(): void
    {
        $me = $this->admin(817);
        AdminNote::factory()->shared()->count(5)->create(['user_id' => $me->id, 'body' => str_repeat('<&> довгий текст ', 235)]);

        $this->pressButton(817, 'note_list:shared:1');

        $payload = $this->lastPayload();
        $this->assertLessThan(2000, mb_strlen($payload['text']));
        $this->assertStringContainsString('…', $payload['text']);
        $this->assertSame('HTML', $payload['parse_mode'] ?? null);
        foreach (collect($payload['reply_markup']['inline_keyboard'])->flatten(1) as $button) {
            $this->assertLessThanOrEqual(64, strlen($button['callback_data']));
            $this->assertLessThanOrEqual(45, mb_strlen($button['text']));
        }
    }

    // === Viewing ===

    public function test_author_opens_own_note_with_full_text_and_management_buttons(): void
    {
        $me = $this->admin(818, 'Олена Авторка');
        $body = str_repeat('Довгий рядок нотатки. ', 60);
        $note = AdminNote::factory()->personal()->create(['user_id' => $me->id, 'body' => $body]);

        $this->pressButton(818, "note_view:{$note->id}");

        $payload = $this->lastPayload();
        $this->assertStringContainsString(trim($body), $payload['text']);
        $this->assertStringContainsString('Олена Авторка', $payload['text']);
        $this->assertStringContainsString('Особиста', $payload['text']);
        $this->assertStringContainsString($note->created_at->format('d.m.Y'), $payload['text']);
        $this->assertContains("note_toggle:{$note->id}", $this->callbacksOf($payload));
        $this->assertContains("note_delete:{$note->id}", $this->callbacksOf($payload));
        $this->assertContains('note_list:personal:1', $this->callbacksOf($payload));
    }

    public function test_shared_note_is_visible_to_both_admins_but_only_author_gets_management_buttons(): void
    {
        $author = $this->admin(819, 'Олена Авторка');
        $this->admin(820, 'Тарас Колега');
        $note = AdminNote::factory()->shared()->create(['user_id' => $author->id, 'body' => 'Графік чергувань на свята']);

        $this->pressButton(819, "note_view:{$note->id}");
        $this->assertStringContainsString('Графік чергувань на свята', $this->lastPayload()['text']);
        $this->assertContains("note_toggle:{$note->id}", $this->callbacksOf($this->lastPayload()));

        $this->pressButton(820, "note_view:{$note->id}");
        $colleagueView = $this->lastPayload();
        $this->assertStringContainsString('Графік чергувань на свята', $colleagueView['text']);
        $this->assertStringContainsString('Олена Авторка', $colleagueView['text']);
        $this->assertStringContainsString('Спільна', $colleagueView['text']);
        $this->assertNotContains("note_toggle:{$note->id}", $this->callbacksOf($colleagueView));
        $this->assertNotContains("note_delete:{$note->id}", $this->callbacksOf($colleagueView));
    }

    public function test_maximum_length_note_with_html_is_split_safely_and_fully_delivered(): void
    {
        $me = $this->admin(821);
        $body = str_repeat('<&>"', 1000);
        $note = AdminNote::factory()->personal()->create(['user_id' => $me->id, 'body' => $body]);

        $this->pressButton(821, "note_view:{$note->id}");

        $payloads = $this->sentPayloads();
        $this->assertGreaterThan(1, $payloads->count());

        $delivered = '';
        foreach ($payloads as $index => $payload) {
            $this->assertLessThanOrEqual(4096, mb_strlen($payload['text']));
            $this->assertSame('HTML', $payload['parse_mode'] ?? null, 'A chunk lost HTML mode, so an entity was cut.');
            $this->assertSame(0, preg_match('/&(?!lt;|gt;|amp;)/', $payload['text']), 'A chunk contains a broken entity.');
            $this->assertStringNotContainsString('<&', $payload['text']);

            $text = $index === 0 ? mb_substr($payload['text'], mb_strpos($payload['text'], "\n\n") + 2) : $payload['text'];
            $delivered .= html_entity_decode($text, ENT_NOQUOTES);

            $isLast = $index === $payloads->count() - 1;
            $this->assertSame($isLast, isset($payload['reply_markup']));
        }

        $this->assertSame($body, $delivered);
        $this->assertContains("note_delete:{$note->id}", $this->callbacksOf($payloads->last()));
    }

    public function test_html_in_note_is_escaped_everywhere_and_stored_raw(): void
    {
        $this->admin(822, 'Імя <u>підкреслене</u>');
        $raw = '<b>жирний</b> & <a href="https://example.com">лінк</a> <script>x</script>';
        $escaped = '&lt;b&gt;жирний&lt;/b&gt; &amp; &lt;a href="https://example.com"&gt;лінк&lt;/a&gt; &lt;script&gt;x&lt;/script&gt;';

        $this->sendText(822, '/note '.$raw);

        $note = AdminNote::query()->sole();
        $this->assertSame($raw, $note->body);
        $this->assertStringContainsString($escaped, $this->lastPayload()['text']);
        $this->assertSame('HTML', $this->lastPayload()['parse_mode'] ?? null);

        $this->pressButton(822, 'note_list:personal:1');
        $this->assertStringContainsString($escaped, $this->lastPayload()['text']);
        $this->assertSame('HTML', $this->lastPayload()['parse_mode'] ?? null);

        $this->pressButton(822, "note_view:{$note->id}");
        $this->assertStringContainsString($escaped, $this->lastPayload()['text']);
        $this->assertStringContainsString('Імя &lt;u&gt;підкреслене&lt;/u&gt;', $this->lastPayload()['text']);
        $this->assertSame('HTML', $this->lastPayload()['parse_mode'] ?? null);

        $this->pressButton(822, "note_delete:{$note->id}");
        $this->assertStringContainsString($escaped, $this->lastPayload()['text']);
        $this->assertSame('HTML', $this->lastPayload()['parse_mode'] ?? null);

        foreach ($this->sentPayloads() as $payload) {
            $this->assertStringNotContainsString('<script>', $payload['text']);
            $this->assertStringNotContainsString('<a href', $payload['text']);
        }
    }

    // === Toggle / delete by author ===

    public function test_author_can_toggle_visibility_both_ways(): void
    {
        $me = $this->admin(823);
        $note = AdminNote::factory()->personal()->create(['user_id' => $me->id]);

        $this->pressButton(823, "note_toggle:{$note->id}");
        $this->assertSame(AdminNote::VISIBILITY_SHARED, $note->fresh()->visibility);
        $this->assertStringContainsString('тепер спільна', $this->lastPayload()['text']);

        $this->pressButton(823, "note_toggle:{$note->id}");
        $this->assertSame(AdminNote::VISIBILITY_PERSONAL, $note->fresh()->visibility);
        $this->assertStringContainsString('тепер особиста', $this->lastPayload()['text']);
    }

    public function test_author_deletes_note_only_after_confirmation(): void
    {
        $me = $this->admin(824);
        $note = AdminNote::factory()->personal()->create(['user_id' => $me->id, 'body' => 'Нотатка на видалення']);

        $this->pressButton(824, "note_delete:{$note->id}");

        $this->assertDatabaseHas('admin_notes', ['id' => $note->id]);
        $this->assertSame(["note_delete_yes:{$note->id}", "note_view:{$note->id}"], $this->callbacksOf($this->lastPayload()));

        $this->pressButton(824, "note_view:{$note->id}");
        $this->assertDatabaseHas('admin_notes', ['id' => $note->id]);

        $this->pressButton(824, "note_delete_yes:{$note->id}");

        $this->assertDatabaseMissing('admin_notes', ['id' => $note->id]);
        $this->assertStringContainsString('видалено', $this->lastPayload()['text']);
    }

    public function test_colleague_cannot_toggle_or_delete_a_shared_note_of_another_admin(): void
    {
        $author = $this->admin(825);
        $this->admin(826);
        $note = AdminNote::factory()->shared()->create(['user_id' => $author->id, 'body' => 'Спільна нотатка автора']);

        $this->pressButton(826, "note_toggle:{$note->id}");
        $this->pressButton(826, "note_delete:{$note->id}");
        $this->assertNotContains("note_delete_yes:{$note->id}", $this->callbacksOf($this->lastPayload()));
        $this->pressButton(826, "note_delete_yes:{$note->id}");

        $this->assertDatabaseHas('admin_notes', ['id' => $note->id, 'visibility' => AdminNote::VISIBILITY_SHARED, 'body' => 'Спільна нотатка автора']);
        $this->assertSentText('лише її автор');
    }

    // === Privacy of personal notes ===

    public function test_personal_note_cannot_be_opened_toggled_or_deleted_by_another_admin_via_forged_callback(): void
    {
        $authorA = $this->admin(827, 'Адмін А');
        $this->admin(828, 'Адмін Б');
        $note = AdminNote::factory()->personal()->create(['user_id' => $authorA->id, 'body' => 'Дуже особиста таємниця адміна А']);

        foreach (["note_view:{$note->id}", "note_toggle:{$note->id}", "note_delete:{$note->id}", "note_delete_yes:{$note->id}"] as $index => $data) {
            $this->pressButton(828, $data);

            $this->assertCount($index + 1, $this->sentPayloads());
            $payload = $this->lastPayload();
            $this->assertStringContainsString('Нотатку не знайдено', $payload['text'], "Callback {$data} was not refused.");
            $this->assertSame(['note_new', 'note_list:personal:1', 'note_list:shared:1', 'adminpanel_menu'], $this->callbacksOf($payload));
        }

        $this->assertNothingSentContaining('таємниця');
        $this->assertNothingSentContaining('Адмін А');
        $this->assertDatabaseHas('admin_notes', [
            'id' => $note->id,
            'visibility' => AdminNote::VISIBILITY_PERSONAL,
            'body' => 'Дуже особиста таємниця адміна А',
        ]);
    }

    public function test_note_made_personal_again_disappears_for_the_colleague(): void
    {
        $author = $this->admin(829);
        $this->admin(830);
        $note = AdminNote::factory()->shared()->create(['user_id' => $author->id, 'body' => 'Спочатку спільна, потім ні']);

        $this->pressButton(830, "note_view:{$note->id}");
        $this->assertStringContainsString('Спочатку спільна, потім ні', $this->lastPayload()['text']);

        $this->pressButton(829, "note_toggle:{$note->id}");

        $this->pressButton(830, "note_view:{$note->id}");
        $this->assertStringContainsString('Нотатку не знайдено', $this->lastPayload()['text']);
        $this->pressButton(830, 'note_list:shared:1');
        $this->assertStringNotContainsString('Спочатку спільна, потім ні', $this->lastPayload()['text']);
    }

    public function test_missing_or_malformed_note_ids_are_handled_gracefully(): void
    {
        $this->admin(831);

        foreach (['note_view:999999', 'note_view:abc', 'note_view', 'note_toggle:999999', 'note_delete:0', 'note_delete_yes:-1'] as $data) {
            $this->pressButton(831, $data);
            $this->assertStringContainsString('Нотатку не знайдено', $this->lastPayload()['text']);
        }

        $this->pressButton(831, 'note_something_unknown');
        $this->assertContains('note_new', $this->callbacksOf($this->lastPayload()));
        $this->assertNothingSentContaining('Сталася помилка');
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
            User::factory()->create(['role' => $role, 'is_active' => $isActive, 'telegram_id' => 850]);
        }
        $author = $this->admin(851);
        $shared = AdminNote::factory()->shared()->create(['user_id' => $author->id, 'body' => 'Спільна таємниця адмінів']);
        $personal = AdminNote::factory()->personal()->create(['user_id' => $author->id, 'body' => 'Особиста таємниця адміна']);

        $forged = [
            'note_menu', 'note_new', 'note_start:personal', 'note_start:shared',
            'note_list:personal:1', 'note_list:shared:1',
            "note_view:{$shared->id}", "note_view:{$personal->id}",
            "note_toggle:{$shared->id}", "note_delete:{$shared->id}", "note_delete_yes:{$shared->id}",
            "note_delete_yes:{$personal->id}",
        ];

        foreach ($forged as $index => $data) {
            $this->pressButton(850, $data);
            $this->assertCount($index + 1, $this->sentPayloads(), "Callback {$data} did not answer exactly once.");
            $this->assertSame(TelegramProfileService::CRM_ADMIN_ONLY_MESSAGE, $this->lastPayload()['text'], "Callback {$data} was not refused.");
            $this->assertNull($this->stateOf(850), "Callback {$data} left a state behind.");
        }

        $this->assertSame(2, AdminNote::query()->count());
        $this->assertSame(AdminNote::VISIBILITY_SHARED, $shared->fresh()->visibility);
        $this->assertNothingSentContaining('таємниця');
    }

    #[DataProvider('nonCrmAdminProvider')]
    public function test_non_crm_admins_are_refused_on_commands_and_leftover_state(?string $role, bool $isActive): void
    {
        if ($role !== null) {
            User::factory()->create(['role' => $role, 'is_active' => $isActive, 'telegram_id' => 852]);
        }

        foreach (['/note Моя спроба', '/note', '/notes', '/notes@clinic_it_bot'] as $command) {
            $this->sendText(852, $command);
            $this->assertSame('❌ Недостатньо прав.', $this->lastPayload()['text'], "Command {$command} was not refused.");
            $this->assertNull($this->stateOf(852));
        }

        app(StateManager::class)->setUserState(852, NotesHandler::STATE_AWAITING_TEXT, ['visibility' => AdminNote::VISIBILITY_SHARED]);
        $this->sendText(852, 'Спроба через залишений стан');

        $this->assertSame(TelegramProfileService::CRM_ADMIN_ONLY_MESSAGE, $this->lastPayload()['text']);
        $this->assertNull($this->stateOf(852));
        $this->assertSame(0, AdminNote::query()->count());
    }

    public function test_director_does_not_see_shared_notes_through_the_bot(): void
    {
        User::factory()->create(['role' => 'director', 'telegram_id' => 853]);
        $author = $this->admin(854);
        $note = AdminNote::factory()->shared()->create(['user_id' => $author->id, 'body' => 'Спільна таємниця адмінів']);

        $this->pressButton(853, "note_view:{$note->id}");
        $this->pressButton(853, 'note_list:shared:1');

        $this->assertNothingSentContaining('таємниця');
    }

    // === Ban ===

    public function test_banned_profile_gets_refusal_and_no_note_is_saved_or_shown(): void
    {
        $admin = $this->admin(860);
        TelegramProfile::query()->create(['telegram_user_id' => 860, 'telegram_chat_id' => 860, 'banned_at' => now()]);
        $note = AdminNote::factory()->personal()->create(['user_id' => $admin->id, 'body' => 'Нотатка до бану']);
        app(StateManager::class)->setUserState(860, NotesHandler::STATE_AWAITING_TEXT, ['visibility' => AdminNote::VISIBILITY_PERSONAL]);

        $this->sendText(860, 'Текст від забаненого');
        $this->sendText(860, '/note Команда від забаненого');
        $this->sendText(860, '/notes');
        $this->pressButton(860, 'note_start:shared');
        $this->pressButton(860, "note_view:{$note->id}");
        $this->pressButton(860, "note_delete_yes:{$note->id}");

        $this->assertSame(1, AdminNote::query()->count());
        $this->assertDatabaseHas('admin_notes', ['id' => $note->id]);
        $this->assertNull($this->stateOf(860));
        $this->assertCount(6, $this->sentPayloads());
        foreach ($this->sentPayloads() as $payload) {
            $this->assertSame(TelegramProfileService::BANNED_MESSAGE, $payload['text']);
        }
    }

    // === Model API used by the bot and the web ===

    public function test_visible_to_scope_follows_role_rules(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $director = User::factory()->create(['role' => 'director']);
        $keeper = User::factory()->create(['role' => 'warehouse_keeper']);

        $ownPersonal = AdminNote::factory()->personal()->create(['user_id' => $admin->id]);
        $ownShared = AdminNote::factory()->shared()->create(['user_id' => $admin->id]);
        AdminNote::factory()->personal()->create(['user_id' => $otherAdmin->id]);
        $otherShared = AdminNote::factory()->shared()->create(['user_id' => $otherAdmin->id]);

        $this->assertEqualsCanonicalizing(
            [$ownPersonal->id, $ownShared->id, $otherShared->id],
            AdminNote::query()->visibleTo($admin)->pluck('id')->all()
        );
        $this->assertEqualsCanonicalizing(
            [$ownShared->id, $otherShared->id],
            AdminNote::query()->visibleTo($director)->pluck('id')->all()
        );
        $this->assertSame([], AdminNote::query()->visibleTo($keeper)->pluck('id')->all());
        $this->assertSame(1, AdminNote::query()->visibleTo($admin)->personal()->count());
        $this->assertSame(2, AdminNote::query()->shared()->count());
        $this->assertTrue($ownShared->isShared());
        $this->assertFalse($ownPersonal->isShared());
        $this->assertTrue($ownPersonal->user->is($admin));
    }
}
