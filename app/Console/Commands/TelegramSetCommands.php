<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Telegram\BotCommandRegistry;
use App\Services\Telegram\CommandMenuService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class TelegramSetCommands extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'telegram:set-commands {--reset : Видалити меню команд (типове та персональні) замість встановлення}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Реєструє меню команд бота в Telegram: загальне для всіх і розширене для директорів та адміністраторів CRM';

    /**
     * Execute the console command.
     */
    public function handle(CommandMenuService $menus): int
    {
        $isReset = (bool) $this->option('reset');

        $defaultSucceeded = $isReset ? $menus->resetDefaultMenu() : $menus->setDefaultMenu();
        $defaultError = $menus->lastError();

        $rows = [[
            'Усі користувачі',
            '—',
            'default',
            $isReset ? '—' : BotCommandRegistry::audienceLabel(BotCommandRegistry::AUDIENCE_PUBLIC),
            $defaultSucceeded ? $this->successLabel($isReset) : 'ПОМИЛКА: '.$defaultError,
        ]];

        $warnings = 0;

        foreach ($this->privilegedUsers() as $user) {
            [$row, $isWarning] = $this->processUser($menus, $user, $isReset);
            $rows[] = $row;
            $warnings += $isWarning ? 1 : 0;
        }

        $this->table(['Користувач', 'Роль', 'Chat ID', 'Набір команд', 'Результат'], $rows);

        if ($warnings > 0) {
            $this->warn("Попереджень: {$warnings}. Користувач має хоча б раз натиснути /start у боті, після чого запустіть команду ще раз.");
        }

        if (! $defaultSucceeded) {
            $this->error('Не вдалося оновити типове меню команд: '.$defaultError);

            return self::FAILURE;
        }

        $this->info($isReset ? 'Меню команд видалено.' : 'Меню команд оновлено.');

        return self::SUCCESS;
    }

    /**
     * @return array{0: list<string>, 1: bool} table row and whether it is a warning
     */
    private function processUser(CommandMenuService $menus, User $user, bool $isReset): array
    {
        $telegramId = $user->telegram_id ? (int) $user->telegram_id : null;
        $audience = $menus->audienceFor($user->role, (bool) $user->is_active, $telegramId);
        $label = $audience !== null ? BotCommandRegistry::audienceLabel($audience) : '—';

        if ($telegramId === null) {
            return [[$user->name, $user->role, '—', '—', 'пропущено: Telegram не прив\'язано'], false];
        }

        $chatId = $menus->chatIdFor($telegramId);

        if ($isReset) {
            return $this->resultRow($menus, $menus->resetChatMenu($chatId), $user, $chatId, '—', true);
        }

        if ($audience === null) {
            return [[$user->name, $user->role, (string) $chatId, '—', 'пропущено: користувач неактивний'], false];
        }

        return $this->resultRow($menus, $menus->setChatMenu($chatId, $audience), $user, $chatId, $label, false);
    }

    /**
     * @return array{0: list<string>, 1: bool}
     */
    private function resultRow(CommandMenuService $menus, bool $succeeded, User $user, int $chatId, string $label, bool $isReset): array
    {
        if ($succeeded) {
            return [[$user->name, $user->role, (string) $chatId, $label, $this->successLabel($isReset)], false];
        }

        $reason = $menus->lastErrorIsChatNotFound()
            ? 'пропущено: користувач ще не запускав бота (chat not found)'
            : 'пропущено: '.$menus->lastError();

        return [[$user->name, $user->role, (string) $chatId, $label, $reason], true];
    }

    private function successLabel(bool $isReset): string
    {
        return $isReset ? 'видалено' : 'встановлено';
    }

    /**
     * Admins and directors, including the ones that will be skipped, so the summary explains why.
     *
     * @return Collection<int, User>
     */
    private function privilegedUsers(): Collection
    {
        return User::query()
            ->whereIn('role', ['admin', 'director'])
            ->orderBy('role')
            ->orderBy('name')
            ->get();
    }
}
