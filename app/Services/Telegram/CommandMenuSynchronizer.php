<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Applies a user's command-menu change to Telegram without making the caller wait for it.
 *
 * During an HTTP request the change is queued and applied once the response has been sent
 * (application "terminating" phase, no queue worker involved). Outside of an HTTP request
 * (artisan, tinker, queue jobs) there is no response to wait for, so it is applied right away.
 * In both cases nothing happens before the surrounding database transaction commits.
 *
 * @phpstan-type MenuChange array{user_id: int|string|null, old_audience: ?string, old_telegram_id: ?int, new_audience: ?string, new_telegram_id: ?int}
 */
class CommandMenuSynchronizer
{
    private bool $isHandlingHttpRequest = false;

    /**
     * @var list<MenuChange>
     */
    private array $pendingChanges = [];

    /**
     * The menu service is resolved only when a change is applied, so that tracking the
     * request lifecycle on every request does not build the Telegram client.
     */
    private function menus(): CommandMenuService
    {
        return app(CommandMenuService::class);
    }

    public function httpRequestStarted(): void
    {
        $this->isHandlingHttpRequest = true;
    }

    /**
     * The audiences and Telegram ids must be the values captured when the change was observed:
     * by the time this runs the model no longer knows its previous attributes.
     */
    public function schedule(
        int|string|null $userId,
        ?string $oldAudience,
        ?int $oldTelegramId,
        ?string $newAudience,
        ?int $newTelegramId
    ): void {
        if ($oldAudience === null && $newAudience === null) {
            return;
        }

        $change = [
            'user_id' => $userId,
            'old_audience' => $oldAudience,
            'old_telegram_id' => $oldTelegramId,
            'new_audience' => $newAudience,
            'new_telegram_id' => $newTelegramId,
        ];

        DB::afterCommit(function () use ($change): void {
            if ($this->isHandlingHttpRequest) {
                $this->pendingChanges[] = $change;

                return;
            }

            $this->apply($change);
        });
    }

    /**
     * Applies everything queued during the HTTP request; called once the response has been sent.
     */
    public function flush(): void
    {
        $this->isHandlingHttpRequest = false;

        $changes = $this->pendingChanges;
        $this->pendingChanges = [];

        foreach ($changes as $change) {
            $this->apply($change);
        }
    }

    public function hasPendingChanges(): bool
    {
        return $this->pendingChanges !== [];
    }

    /**
     * Never throws: a failure is logged once as a warning and swallowed.
     *
     * @param  MenuChange  $change
     */
    private function apply(array $change): void
    {
        $failures = [];

        try {
            $mustResetOldChat = $change['old_audience'] !== null
                && $change['old_telegram_id'] !== null
                && ($change['new_audience'] === null || $change['old_telegram_id'] !== $change['new_telegram_id']);

            if ($mustResetOldChat) {
                $chatId = $this->menus()->chatIdFor($change['old_telegram_id']);

                if (! $this->menus()->resetChatMenu($chatId, true)) {
                    $failures[] = $this->failure('reset', $chatId);
                }
            }

            if ($change['new_audience'] !== null && $change['new_telegram_id'] !== null) {
                $chatId = $this->menus()->chatIdFor($change['new_telegram_id']);

                if (! $this->menus()->setChatMenu($chatId, $change['new_audience'], true)) {
                    $failures[] = $this->failure('set', $chatId);
                }
            }
        } catch (Throwable $exception) {
            $failures[] = ['action' => 'sync', 'scope' => null, 'error' => class_basename($exception)];
        }

        if ($failures === []) {
            return;
        }

        try {
            Log::warning('Telegram command menu was not updated', [
                'user_id' => $change['user_id'],
                'old_audience' => $change['old_audience'],
                'new_audience' => $change['new_audience'],
                'failures' => $failures,
            ]);
        } catch (Throwable) {
            return;
        }
    }

    /**
     * @return array{action: string, scope: array{type: string, chat_id: int}, error: ?string}
     */
    private function failure(string $action, int $chatId): array
    {
        return [
            'action' => $action,
            'scope' => ['type' => 'chat', 'chat_id' => $chatId],
            'error' => $this->menus()->lastError(),
        ];
    }
}
