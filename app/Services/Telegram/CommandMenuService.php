<?php

namespace App\Services\Telegram;

use App\Models\TelegramProfile;

/**
 * Registers the Telegram "/" command menus built from BotCommandRegistry.
 */
class CommandMenuService
{
    public function __construct(private TelegramService $telegram) {}

    /**
     * The elevated menu a CRM user is entitled to, or null when only the default menu applies.
     */
    public function audienceFor(?string $role, bool $isActive, ?int $telegramId): ?string
    {
        if (! $isActive || ! $telegramId) {
            return null;
        }

        return BotCommandRegistry::audienceForRole($role);
    }

    /**
     * Private chat id of a Telegram user. A stored chat id is used only when it is a
     * private chat (positive id), so a group chat can never receive an admin menu.
     */
    public function chatIdFor(int $telegramId): int
    {
        $chatId = TelegramProfile::query()
            ->where('telegram_user_id', $telegramId)
            ->value('telegram_chat_id');

        return $chatId !== null && (int) $chatId > 0 ? (int) $chatId : $telegramId;
    }

    public function setDefaultMenu(): bool
    {
        return $this->telegram->setMyCommands(
            BotCommandRegistry::menuFor(BotCommandRegistry::AUDIENCE_PUBLIC)
        );
    }

    public function resetDefaultMenu(): bool
    {
        return $this->telegram->deleteMyCommands();
    }

    /**
     * @param  bool  $brief  best-effort call with a short timeout, see TelegramService::setMyCommands()
     */
    public function setChatMenu(int $chatId, string $audience, bool $brief = false): bool
    {
        return $this->telegram->setMyCommands(
            BotCommandRegistry::menuFor($audience),
            $this->chatScope($chatId),
            $brief
        );
    }

    /**
     * Drops the chat-specific menu so the chat falls back to the default one.
     *
     * @param  bool  $brief  best-effort call with a short timeout, see TelegramService::deleteMyCommands()
     */
    public function resetChatMenu(int $chatId, bool $brief = false): bool
    {
        return $this->telegram->deleteMyCommands($this->chatScope($chatId), $brief);
    }

    public function lastError(): ?string
    {
        return $this->telegram->getLastErrorDescription();
    }

    /**
     * True when Telegram refused the scope because the user has never started the bot.
     */
    public function lastErrorIsChatNotFound(): bool
    {
        return str_contains(mb_strtolower((string) $this->lastError()), 'chat not found');
    }

    /**
     * @return array{type: string, chat_id: int}
     */
    private function chatScope(int $chatId): array
    {
        return ['type' => 'chat', 'chat_id' => $chatId];
    }
}
