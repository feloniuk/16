<?php

namespace App\Services\Telegram;

/**
 * Single source of truth for the bot's slash commands: the Telegram "/" menu
 * (setMyCommands) and the /help text are both built from this list.
 */
class BotCommandRegistry
{
    public const AUDIENCE_PUBLIC = 'public';

    public const AUDIENCE_RECOGNIZED_ADMIN = 'recognized_admin';

    public const AUDIENCE_CRM_ADMIN = 'crm_admin';

    /**
     * Each audience also sees the commands of every audience listed before it.
     *
     * @var list<string>
     */
    private const AUDIENCE_ORDER = [
        self::AUDIENCE_PUBLIC,
        self::AUDIENCE_RECOGNIZED_ADMIN,
        self::AUDIENCE_CRM_ADMIN,
    ];

    /**
     * @var array<string, string>
     */
    private const HELP_HEADINGS = [
        self::AUDIENCE_PUBLIC => '📞 <b>Команди:</b>',
        self::AUDIENCE_RECOGNIZED_ADMIN => '🛠 <b>Адміністрування:</b>',
        self::AUDIENCE_CRM_ADMIN => '👑 <b>Журнал робіт і нотатки (адміністратори CRM):</b>',
    ];

    /**
     * @var array<string, string>
     */
    private const AUDIENCE_LABELS = [
        self::AUDIENCE_PUBLIC => 'загальні',
        self::AUDIENCE_RECOGNIZED_ADMIN => 'загальні + /admin, /status',
        self::AUDIENCE_CRM_ADMIN => 'загальні + /admin, /status + журнал робіт і нотатки',
    ];

    /**
     * @var list<array{command: string, description: string, audience: string, argument?: string}>
     */
    private const COMMANDS = [
        ['command' => 'start', 'description' => 'Головне меню', 'audience' => self::AUDIENCE_PUBLIC],
        ['command' => 'help', 'description' => 'Довідка', 'audience' => self::AUDIENCE_PUBLIC],
        ['command' => 'cancel', 'description' => 'Скасувати поточну дію', 'audience' => self::AUDIENCE_PUBLIC],
        ['command' => 'admin', 'description' => 'Панель адміністратора', 'audience' => self::AUDIENCE_RECOGNIZED_ADMIN],
        ['command' => 'status', 'description' => 'Статистика системи', 'audience' => self::AUDIENCE_RECOGNIZED_ADMIN],
        ['command' => 'done', 'description' => 'Записати виконану роботу', 'audience' => self::AUDIENCE_CRM_ADMIN, 'argument' => 'текст'],
        ['command' => 'doing', 'description' => 'Записати роботу «в процесі»', 'audience' => self::AUDIENCE_CRM_ADMIN, 'argument' => 'текст'],
        ['command' => 'open', 'description' => 'Відкриті роботи', 'audience' => self::AUDIENCE_CRM_ADMIN],
        ['command' => 'today', 'description' => 'Журнал за сьогодні', 'audience' => self::AUDIENCE_CRM_ADMIN],
        ['command' => 'note', 'description' => 'Зберегти особисту нотатку', 'audience' => self::AUDIENCE_CRM_ADMIN, 'argument' => 'текст'],
        ['command' => 'notes', 'description' => 'Нотатки', 'audience' => self::AUDIENCE_CRM_ADMIN],
    ];

    /**
     * Commands introduced by exactly this audience (without the inherited ones).
     *
     * @return list<array{command: string, description: string, audience: string, argument?: string}>
     */
    public static function ownCommands(string $audience): array
    {
        return array_values(array_filter(
            self::COMMANDS,
            fn (array $command): bool => $command['audience'] === $audience
        ));
    }

    /**
     * Every command the audience may see, inherited ones included.
     *
     * @return list<array{command: string, description: string, audience: string, argument?: string}>
     */
    public static function commandsFor(string $audience): array
    {
        $visibleAudiences = self::visibleAudiences($audience);

        return array_values(array_filter(
            self::COMMANDS,
            fn (array $command): bool => in_array($command['audience'], $visibleAudiences, true)
        ));
    }

    /**
     * Payload for the Bot API setMyCommands "commands" field.
     *
     * @return list<array{command: string, description: string}>
     */
    public static function menuFor(string $audience): array
    {
        return array_map(
            fn (array $command): array => ['command' => $command['command'], 'description' => $command['description']],
            self::commandsFor($audience)
        );
    }

    /**
     * The commands part of the /help message (HTML), grouped by audience.
     */
    public static function helpText(string $audience): string
    {
        $sections = [];

        foreach (self::visibleAudiences($audience) as $visibleAudience) {
            $lines = array_map(
                fn (array $command): string => '/'.$command['command']
                    .(isset($command['argument']) ? ' '.$command['argument'] : '')
                    .' - '.$command['description'],
                self::ownCommands($visibleAudience)
            );

            if ($lines !== []) {
                $sections[] = self::HELP_HEADINGS[$visibleAudience]."\n".implode("\n", $lines);
            }
        }

        return implode("\n\n", $sections);
    }

    public static function audienceLabel(string $audience): string
    {
        return self::AUDIENCE_LABELS[$audience] ?? $audience;
    }

    /**
     * The elevated audience a CRM user belongs to, or null when the default menu applies.
     */
    public static function audienceForRole(?string $role): ?string
    {
        return match ($role) {
            'admin' => self::AUDIENCE_CRM_ADMIN,
            'director' => self::AUDIENCE_RECOGNIZED_ADMIN,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    private static function visibleAudiences(string $audience): array
    {
        $position = array_search($audience, self::AUDIENCE_ORDER, true);

        return array_slice(self::AUDIENCE_ORDER, 0, $position === false ? 1 : $position + 1);
    }
}
