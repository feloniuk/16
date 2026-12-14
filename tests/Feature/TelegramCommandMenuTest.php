<?php

namespace Tests\Feature;

use App\Models\TelegramProfile;
use App\Models\User;
use App\Services\Telegram\BotCommandRegistry;
use App\Services\Telegram\CommandMenuSynchronizer;
use App\Services\Telegram\MessageHandler;
use App\Services\Telegram\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TelegramCommandMenuTest extends TestCase
{
    use RefreshDatabase;

    private const JOURNAL_COMMANDS = ['done', 'doing', 'open', 'today', 'note', 'notes'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.telegram.bot_token' => 'test-token']);

        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);
    }

    private int $requestsSentWhileHandlingRequest = -1;

    private bool $changeWasPendingWhileHandlingRequest = false;

    private function enableObserver(): void
    {
        config(['services.telegram.sync_command_menu' => true]);
    }

    /**
     * A web route that saves a user, recording what had reached Telegram before the response was returned.
     */
    private function registerUserUpdateRoute(): void
    {
        Route::post('/_test/command-menu/{id}', function (int $id): string {
            User::query()->findOrFail($id)->update(request()->only(['role', 'is_active', 'telegram_id']));

            $this->requestsSentWhileHandlingRequest = Http::recorded()->count();
            $this->changeWasPendingWhileHandlingRequest = app(CommandMenuSynchronizer::class)->hasPendingChanges();

            return 'saved';
        });
    }

    private function fakeChatNotFoundFor(int $missingChatId): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*' => function (Request $request) use ($missingChatId) {
            if (($request->data()['scope']['chat_id'] ?? null) === $missingChatId) {
                return Http::response(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: chat not found'], 400);
            }

            return Http::response(['ok' => true, 'result' => true]);
        }]);
    }

    private function fakeFailingApi(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 500, 'description' => 'Internal Server Error'], 500)]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function calls(string $method): Collection
    {
        return Http::recorded()
            ->filter(fn (array $pair) => str_ends_with($pair[0]->url(), '/'.$method))
            ->map(fn (array $pair) => $pair[0]->data())
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function setCallForChat(int $chatId): ?array
    {
        return $this->calls('setMyCommands')->first(fn (array $body) => ($body['scope']['chat_id'] ?? null) === $chatId);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function deleteCallForChat(int $chatId): ?array
    {
        return $this->calls('deleteMyCommands')->first(fn (array $body) => ($body['scope']['chat_id'] ?? null) === $chatId);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<string>
     */
    private function namesOf(array $body): array
    {
        return array_column($body['commands'], 'command');
    }

    private function helpTextFor(int $telegramId): string
    {
        app(MessageHandler::class)->handle([
            'chat' => ['id' => $telegramId],
            'from' => ['id' => $telegramId, 'username' => 'tester'],
            'text' => '/help',
        ]);

        return $this->calls('sendMessage')->last()['text'];
    }

    // === Source of truth ===

    public function test_registry_menus_are_valid_for_the_bot_api_and_nested(): void
    {
        $public = BotCommandRegistry::menuFor(BotCommandRegistry::AUDIENCE_PUBLIC);
        $recognized = BotCommandRegistry::menuFor(BotCommandRegistry::AUDIENCE_RECOGNIZED_ADMIN);
        $crmAdmin = BotCommandRegistry::menuFor(BotCommandRegistry::AUDIENCE_CRM_ADMIN);

        $this->assertSame(['start', 'help', 'cancel'], array_column($public, 'command'));
        $this->assertSame(['start', 'help', 'cancel', 'admin', 'status'], array_column($recognized, 'command'));
        $this->assertSame(
            ['start', 'help', 'cancel', 'admin', 'status', ...self::JOURNAL_COMMANDS],
            array_column($crmAdmin, 'command')
        );

        foreach ($crmAdmin as $command) {
            $this->assertSame(['command', 'description'], array_keys($command));
            $this->assertMatchesRegularExpression('/^[a-z0-9_]{1,32}$/', $command['command']);
            $this->assertNotSame('', $command['description']);
            $this->assertLessThanOrEqual(256, mb_strlen($command['description']));
        }

        $this->assertSame(
            array_column($public, 'command'),
            array_column(BotCommandRegistry::menuFor('unknown-audience'), 'command')
        );
    }

    // === telegram:set-commands ===

    public function test_set_commands_registers_default_and_scoped_menus(): void
    {
        User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9001, 'name' => 'Адмін Олена']);
        User::factory()->create(['role' => 'director', 'is_active' => true, 'telegram_id' => 9002, 'name' => 'Директор Ігор']);
        User::factory()->create(['role' => 'admin', 'is_active' => false, 'telegram_id' => 9003, 'name' => 'Вимкнений Адмін']);
        User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9004]);
        User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => null, 'name' => 'Адмін Без Телеграма']);
        User::factory()->create(['role' => 'user', 'is_active' => true, 'telegram_id' => 9005]);

        $this->artisan('telegram:set-commands')
            ->expectsOutputToContain('Адмін Олена')
            ->expectsOutputToContain('пропущено: користувач неактивний')
            ->expectsOutputToContain("пропущено: Telegram не прив'язано")
            ->assertExitCode(0);

        $setCalls = $this->calls('setMyCommands');
        $this->assertCount(3, $setCalls);
        $this->assertCount(0, $this->calls('deleteMyCommands'));

        $default = $setCalls->first(fn (array $body) => ! isset($body['scope']));
        $this->assertNotNull($default);
        $this->assertSame(['start', 'help', 'cancel'], $this->namesOf($default));

        $adminCall = $this->setCallForChat(9001);
        $this->assertNotNull($adminCall);
        $this->assertSame('chat', $adminCall['scope']['type']);
        $this->assertSame(
            ['start', 'help', 'cancel', 'admin', 'status', ...self::JOURNAL_COMMANDS],
            $this->namesOf($adminCall)
        );

        $directorCall = $this->setCallForChat(9002);
        $this->assertNotNull($directorCall);
        $this->assertSame(['start', 'help', 'cancel', 'admin', 'status'], $this->namesOf($directorCall));
        $this->assertEmpty(array_intersect(self::JOURNAL_COMMANDS, $this->namesOf($directorCall)));

        foreach ([9003, 9004, 9005] as $chatId) {
            $this->assertNull($this->setCallForChat($chatId));
        }
    }

    public function test_set_commands_prefers_private_chat_id_from_profile_and_ignores_group_chat_ids(): void
    {
        User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9011]);
        User::factory()->create(['role' => 'director', 'is_active' => true, 'telegram_id' => 9012]);
        TelegramProfile::query()->create(['telegram_user_id' => 9011, 'telegram_chat_id' => 9911]);
        TelegramProfile::query()->create(['telegram_user_id' => 9012, 'telegram_chat_id' => -100500]);

        $this->artisan('telegram:set-commands')->assertExitCode(0);

        $this->assertNotNull($this->setCallForChat(9911));
        $this->assertNull($this->setCallForChat(9011));
        $this->assertNotNull($this->setCallForChat(9012));
        $this->assertNull($this->setCallForChat(-100500));
    }

    public function test_chat_not_found_for_one_user_is_reported_and_does_not_stop_the_others(): void
    {
        User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9021, 'name' => 'Адмін Аа']);
        User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9022, 'name' => 'Адмін Бб']);
        User::factory()->create(['role' => 'director', 'is_active' => true, 'telegram_id' => 9023]);
        $this->fakeChatNotFoundFor(9021);

        $this->artisan('telegram:set-commands')
            ->expectsOutputToContain('chat not found')
            ->expectsOutputToContain('Попереджень: 1')
            ->assertExitCode(0);

        $this->assertNotNull($this->setCallForChat(9021));
        $this->assertNotNull($this->setCallForChat(9022));
        $this->assertNotNull($this->setCallForChat(9023));
    }

    public function test_set_commands_fails_only_when_default_scope_fails(): void
    {
        User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9031]);
        $this->fakeFailingApi();

        $this->artisan('telegram:set-commands')
            ->expectsOutputToContain('Не вдалося оновити типове меню команд')
            ->assertExitCode(1);
    }

    public function test_set_commands_without_bot_token_fails_without_http_calls(): void
    {
        config(['services.telegram.bot_token' => '']);

        $this->artisan('telegram:set-commands')->assertExitCode(1);

        Http::assertNothingSent();
    }

    public function test_reset_option_deletes_default_and_scoped_menus(): void
    {
        User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9041]);
        User::factory()->create(['role' => 'director', 'is_active' => false, 'telegram_id' => 9042]);
        User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9043]);

        $this->artisan('telegram:set-commands', ['--reset' => true])
            ->expectsOutputToContain('Меню команд видалено')
            ->assertExitCode(0);

        $deleteCalls = $this->calls('deleteMyCommands');
        $this->assertCount(0, $this->calls('setMyCommands'));
        $this->assertCount(3, $deleteCalls);
        $this->assertNotNull($deleteCalls->first(fn (array $body) => ! isset($body['scope'])));
        $this->assertSame('chat', $this->deleteCallForChat(9041)['scope']['type']);
        $this->assertNotNull($this->deleteCallForChat(9042));
        $this->assertNull($this->deleteCallForChat(9043));
    }

    // === User observer ===

    public function test_observer_is_silent_unless_enabled_in_tests(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9100]);
        $user->update(['is_active' => false]);

        Http::assertNothingSent();
    }

    public function test_promoting_linked_user_to_admin_sets_scoped_admin_menu(): void
    {
        $this->enableObserver();
        $user = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9101]);
        Http::assertNothingSent();

        $user->update(['role' => 'admin']);

        $this->assertCount(1, Http::recorded());
        $call = $this->setCallForChat(9101);
        $this->assertNotNull($call);
        $this->assertContains('done', $this->namesOf($call));
        $this->assertContains('admin', $this->namesOf($call));
    }

    public function test_creating_linked_director_sets_recognized_admin_menu(): void
    {
        $this->enableObserver();

        User::factory()->create(['role' => 'director', 'telegram_id' => 9102]);

        $call = $this->setCallForChat(9102);
        $this->assertNotNull($call);
        $this->assertSame(['start', 'help', 'cancel', 'admin', 'status'], $this->namesOf($call));
    }

    public function test_deactivating_admin_resets_chat_menu(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9103]);
        $this->enableObserver();

        $user->is_active = false;
        $user->save();

        $this->assertCount(1, Http::recorded());
        $this->assertNotNull($this->deleteCallForChat(9103));
    }

    public function test_demoting_admin_to_regular_role_resets_chat_menu(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9104]);
        $this->enableObserver();

        $user->update(['role' => 'warehouse_keeper']);

        $this->assertCount(1, Http::recorded());
        $this->assertNotNull($this->deleteCallForChat(9104));
    }

    public function test_demoting_admin_to_director_replaces_menu_without_journal_commands(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9105]);
        $this->enableObserver();

        $user->update(['role' => 'director']);

        $this->assertCount(1, Http::recorded());
        $this->assertSame(['start', 'help', 'cancel', 'admin', 'status'], $this->namesOf($this->setCallForChat(9105)));
    }

    public function test_changing_telegram_id_cleans_old_chat_and_sets_new_one(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9106]);
        $this->enableObserver();

        $user->update(['telegram_id' => '9107']);

        $this->assertCount(2, Http::recorded());
        $this->assertNotNull($this->deleteCallForChat(9106));
        $this->assertNotNull($this->setCallForChat(9107));
    }

    public function test_unlinking_telegram_resets_old_chat(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9108]);
        $this->enableObserver();

        $user->update(['telegram_id' => null]);

        $this->assertCount(1, Http::recorded());
        $this->assertNotNull($this->deleteCallForChat(9108));
    }

    public function test_deleting_admin_resets_chat_menu(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9109]);
        $this->enableObserver();

        $user->delete();

        $this->assertNotNull($this->deleteCallForChat(9109));
    }

    public function test_menu_is_synced_only_after_commit_and_never_after_rollback(): void
    {
        $user = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9115]);
        $this->enableObserver();

        try {
            DB::transaction(function () use ($user): void {
                $user->update(['role' => 'admin']);

                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
            Http::assertNothingSent();
        }

        DB::transaction(function () use ($user): void {
            $user->refresh()->update(['role' => 'director']);
            Http::assertNothingSent();
        });

        $this->assertNotNull($this->setCallForChat(9115));
    }

    public function test_unrelated_changes_and_unprivileged_users_send_nothing(): void
    {
        $this->enableObserver();
        $keeper = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9110]);
        $unlinkedAdmin = User::factory()->create(['role' => 'user', 'is_active' => true, 'telegram_id' => null]);
        config(['services.telegram.sync_command_menu' => false]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9111]);
        $this->enableObserver();

        $admin->update(['name' => 'Нове Ім\'я']);
        $admin->save();
        $keeper->update(['is_active' => false, 'telegram_id' => 9112]);
        $unlinkedAdmin->update(['role' => 'admin']);

        Http::assertNothingSent();
    }

    public function test_failing_telegram_api_does_not_prevent_saving_the_user(): void
    {
        $this->enableObserver();
        $this->fakeFailingApi();

        $user = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9113]);
        $user->update(['role' => 'admin', 'name' => 'Підвищений']);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'admin', 'name' => 'Підвищений']);
        $this->assertNotNull($this->setCallForChat(9113));
    }

    public function test_exception_thrown_by_http_client_does_not_prevent_saving_the_user(): void
    {
        $this->enableObserver();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['https://api.telegram.org/*' => fn () => throw new \RuntimeException('network down')]);

        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9114]);
        $user->update(['is_active' => false]);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false]);
    }

    // === Test environment never sees real credentials ===

    public function test_test_environment_uses_fake_telegram_credentials_and_disables_menu_sync(): void
    {
        $telegramConfig = (require config_path('services.php'))['telegram'];

        $this->assertSame('test-token', env('TELEGRAM_BOT_TOKEN'));
        $this->assertSame('test-token', $telegramConfig['bot_token']);
        $this->assertSame('test-webhook-secret', $telegramConfig['webhook_secret']);
        $this->assertFalse($telegramConfig['sync_command_menu']);

        $this->assertSame('test-token', config('services.telegram.bot_token'));
        $this->assertFalse(config('services.telegram.sync_command_menu'));
    }

    public function test_unfaked_http_request_fails_instead_of_reaching_the_network(): void
    {
        $this->expectException(StrayRequestException::class);

        Http::get('https://example.com/not-faked');
    }

    // === Menu sync never blocks the web request ===

    public function test_disabled_sync_sends_nothing_on_role_change_even_after_the_response(): void
    {
        $user = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9300]);
        $this->registerUserUpdateRoute();

        $this->post('/_test/command-menu/'.$user->id, ['role' => 'admin'])->assertOk();
        $this->app->terminate();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'admin']);
        $this->assertFalse(app(CommandMenuSynchronizer::class)->hasPendingChanges());
        Http::assertNothingSent();
    }

    public function test_web_request_syncs_menu_only_after_the_response_has_been_handled(): void
    {
        $user = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9301]);
        $this->enableObserver();
        $this->registerUserUpdateRoute();

        $this->post('/_test/command-menu/'.$user->id, ['role' => 'admin'])->assertOk();

        $this->assertSame(0, $this->requestsSentWhileHandlingRequest);
        $this->assertTrue($this->changeWasPendingWhileHandlingRequest);
        $this->assertCount(1, Http::recorded());
        $this->assertContains('done', $this->namesOf($this->setCallForChat(9301)));
    }

    public function test_sync_waits_for_the_terminating_phase_and_runs_only_once(): void
    {
        $user = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9302]);
        $this->enableObserver();
        app(CommandMenuSynchronizer::class)->httpRequestStarted();

        $user->role = 'director';
        $user->save();

        Http::assertNothingSent();
        $this->assertTrue(app(CommandMenuSynchronizer::class)->hasPendingChanges());

        $this->app->terminate();

        $this->assertCount(1, Http::recorded());
        $this->assertSame(['start', 'help', 'cancel', 'admin', 'status'], $this->namesOf($this->setCallForChat(9302)));

        $this->app->terminate();

        $this->assertCount(1, Http::recorded());
    }

    public function test_old_telegram_chat_is_reset_using_the_value_captured_before_the_change(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9303]);
        $this->enableObserver();
        app(CommandMenuSynchronizer::class)->httpRequestStarted();

        $user->update(['telegram_id' => '9304']);
        $this->assertSame('9304', (string) $user->getOriginal('telegram_id'));
        $user->forceFill(['telegram_id' => '9399', 'role' => 'warehouse_keeper']);
        Http::assertNothingSent();

        $this->app->terminate();

        $this->assertCount(2, Http::recorded());
        $this->assertNotNull($this->deleteCallForChat(9303));
        $this->assertContains('done', $this->namesOf($this->setCallForChat(9304)));
        $this->assertNull($this->setCallForChat(9399));
    }

    public function test_deleted_user_chat_is_reset_after_the_response_from_captured_values(): void
    {
        $user = User::factory()->create(['role' => 'director', 'is_active' => true, 'telegram_id' => 9305]);
        $this->enableObserver();
        app(CommandMenuSynchronizer::class)->httpRequestStarted();

        $user->delete();
        Http::assertNothingSent();

        $this->app->terminate();

        $this->assertCount(1, Http::recorded());
        $this->assertNotNull($this->deleteCallForChat(9305));
    }

    public function test_rolled_back_change_during_web_request_is_never_synced(): void
    {
        $user = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9306]);
        $this->enableObserver();
        app(CommandMenuSynchronizer::class)->httpRequestStarted();

        try {
            DB::transaction(function () use ($user): void {
                $user->update(['role' => 'admin']);

                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
            $this->assertFalse(app(CommandMenuSynchronizer::class)->hasPendingChanges());
        }

        $this->app->terminate();

        Http::assertNothingSent();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'warehouse_keeper']);
    }

    public function test_outside_of_a_web_request_menu_is_synced_inline(): void
    {
        $user = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9307]);
        $this->enableObserver();

        $user->update(['role' => 'admin']);

        $this->assertFalse(app(CommandMenuSynchronizer::class)->hasPendingChanges());
        $this->assertNotNull($this->setCallForChat(9307));
    }

    public function test_failing_telegram_after_the_response_is_swallowed_and_logged_once_as_warning(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9308]);
        $this->enableObserver();
        $this->fakeFailingApi();
        $this->registerUserUpdateRoute();
        Log::spy();

        $this->post('/_test/command-menu/'.$user->id, ['telegram_id' => '9309'])->assertOk();

        $this->assertSame(0, $this->requestsSentWhileHandlingRequest);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'telegram_id' => '9309']);
        $this->assertNotNull($this->deleteCallForChat(9308));
        $this->assertNotNull($this->setCallForChat(9309));

        Log::shouldNotHaveReceived('error');
        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($user): bool {
            return $context['user_id'] === $user->id
                && array_column($context['failures'], 'action') === ['reset', 'set']
                && $context['failures'][0]['scope'] === ['type' => 'chat', 'chat_id' => 9308]
                && $context['failures'][1]['scope'] === ['type' => 'chat', 'chat_id' => 9309]
                && ! str_contains(json_encode($context), 'test-token')
                && ! str_contains(json_encode($context), 'api.telegram.org');
        });
    }

    public function test_unreachable_telegram_does_not_block_the_save_and_is_retried_only_once(): void
    {
        $user = User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9310]);
        $this->enableObserver();
        $attempts = 0;
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*' => function (Request $request) use (&$attempts): void {
            $attempts++;

            throw new ConnectionException('cURL error 28: Operation timed out for '.$request->url());
        }]);
        $this->registerUserUpdateRoute();
        Log::spy();

        $this->post('/_test/command-menu/'.$user->id, ['role' => 'admin'])->assertOk();

        $this->assertSame(0, $this->requestsSentWhileHandlingRequest);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'admin']);
        $this->assertSame(2, $attempts);

        Log::shouldNotHaveReceived('error');
        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($user): bool {
            return $context['user_id'] === $user->id
                && $context['failures'][0]['action'] === 'set'
                && $context['failures'][0]['scope'] === ['type' => 'chat', 'chat_id' => 9310]
                && str_contains($context['failures'][0]['error'], 'Operation timed out')
                && ! str_contains(json_encode($context), 'test-token');
        });
    }

    public function test_menu_sync_uses_short_timeout_while_other_bot_calls_keep_the_default_one(): void
    {
        $options = [];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*' => function (Request $request, array $requestOptions) use (&$options) {
            $options[basename($request->url()).':'.($request->data()['scope']['chat_id'] ?? $request->data()['chat_id'] ?? 'default')] = $requestOptions;

            return Http::response(['ok' => true, 'result' => true]);
        }]);
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9311]);
        $this->enableObserver();

        $user->update(['telegram_id' => '9312']);
        $menuSyncOptions = $options;
        $options = [];
        config(['services.telegram.sync_command_menu' => false]);
        $this->artisan('telegram:set-commands')->assertExitCode(0);
        app(TelegramService::class)->sendMessage(9312, 'Привіт');

        foreach (['deleteMyCommands:9311', 'setMyCommands:9312'] as $menuSyncCall) {
            $this->assertEquals(5, $menuSyncOptions[$menuSyncCall]['timeout']);
            $this->assertEquals(3, $menuSyncOptions[$menuSyncCall]['connect_timeout']);
        }

        $this->assertEquals(30, $options['setMyCommands:default']['timeout']);
        $this->assertEquals(30, $options['setMyCommands:9312']['timeout']);
        $this->assertEquals(30, $options['sendMessage:9312']['timeout']);
    }

    // === /help uses the same source of truth ===

    public function test_help_for_crm_admin_lists_every_admin_command_from_registry(): void
    {
        User::factory()->create(['role' => 'admin', 'is_active' => true, 'telegram_id' => 9201]);

        $text = $this->helpTextFor(9201);

        foreach (BotCommandRegistry::commandsFor(BotCommandRegistry::AUDIENCE_CRM_ADMIN) as $command) {
            $this->assertStringContainsString('/'.$command['command'], $text);
            $this->assertStringContainsString($command['description'], $text);
        }
        $this->assertStringContainsString(BotCommandRegistry::helpText(BotCommandRegistry::AUDIENCE_CRM_ADMIN), $text);
    }

    public function test_help_for_director_lists_admin_and_status_only(): void
    {
        User::factory()->create(['role' => 'director', 'is_active' => true, 'telegram_id' => 9202]);

        $text = $this->helpTextFor(9202);

        $this->assertStringContainsString('/admin', $text);
        $this->assertStringContainsString('/status', $text);
        $this->assertStringContainsString(BotCommandRegistry::helpText(BotCommandRegistry::AUDIENCE_RECOGNIZED_ADMIN), $text);
        foreach (self::JOURNAL_COMMANDS as $command) {
            $this->assertDoesNotMatchRegularExpression('#/'.$command.'\b#u', $text);
        }
    }

    public function test_help_for_regular_and_unprivileged_users_lists_public_commands_only(): void
    {
        User::factory()->create(['role' => 'warehouse_keeper', 'is_active' => true, 'telegram_id' => 9203]);

        foreach ([9203, 9204] as $telegramId) {
            $text = $this->helpTextFor($telegramId);

            $this->assertStringContainsString(BotCommandRegistry::helpText(BotCommandRegistry::AUDIENCE_PUBLIC), $text);
            $this->assertStringContainsString('/start', $text);
            $this->assertStringContainsString('/cancel', $text);
            foreach (['admin', 'status', ...self::JOURNAL_COMMANDS] as $command) {
                $this->assertDoesNotMatchRegularExpression('#/'.$command.'\b#u', $text);
            }
        }
    }

    public function test_help_for_deactivated_admin_hides_journal_commands(): void
    {
        User::factory()->create(['role' => 'admin', 'is_active' => false, 'telegram_id' => 9205]);

        $text = $this->helpTextFor(9205);

        foreach (self::JOURNAL_COMMANDS as $command) {
            $this->assertDoesNotMatchRegularExpression('#/'.$command.'\b#u', $text);
        }
    }
}
