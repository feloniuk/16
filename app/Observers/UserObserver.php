<?php

namespace App\Observers;

use App\Models\User;
use App\Services\Telegram\CommandMenuService;
use App\Services\Telegram\CommandMenuSynchronizer;

/**
 * Keeps the Telegram "/" command menu of a user's private chat in step with
 * their CRM role, active flag and linked Telegram account.
 *
 * The observer only captures the "before" and "after" state; CommandMenuSynchronizer
 * talks to Telegram later, so saving a user never waits for the Telegram API.
 */
class UserObserver
{
    private const WATCHED_ATTRIBUTES = ['role', 'is_active', 'telegram_id'];

    public function created(User $user): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->synchronizer()->schedule(
            $user->getKey(),
            null,
            null,
            $this->currentAudience($user),
            $this->telegramIdOf($user->telegram_id)
        );
    }

    public function updated(User $user): void
    {
        if (! $this->isEnabled() || ! $user->wasChanged(self::WATCHED_ATTRIBUTES)) {
            return;
        }

        $oldTelegramId = $this->telegramIdOf($user->getOriginal('telegram_id'));
        $oldAudience = $this->menus()->audienceFor(
            $user->getOriginal('role'),
            (bool) ($user->getOriginal('is_active') ?? true),
            $oldTelegramId
        );

        $this->synchronizer()->schedule(
            $user->getKey(),
            $oldAudience,
            $oldTelegramId,
            $this->currentAudience($user),
            $this->telegramIdOf($user->telegram_id)
        );
    }

    public function deleted(User $user): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->synchronizer()->schedule(
            $user->getKey(),
            $this->currentAudience($user),
            $this->telegramIdOf($user->telegram_id),
            null,
            null
        );
    }

    private function currentAudience(User $user): ?string
    {
        return $this->menus()->audienceFor(
            $user->role,
            (bool) ($user->is_active ?? true),
            $this->telegramIdOf($user->telegram_id)
        );
    }

    private function telegramIdOf(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function isEnabled(): bool
    {
        return (bool) config('services.telegram.sync_command_menu');
    }

    private function menus(): CommandMenuService
    {
        return app(CommandMenuService::class);
    }

    private function synchronizer(): CommandMenuSynchronizer
    {
        return app(CommandMenuSynchronizer::class);
    }
}
