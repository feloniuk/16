<?php

namespace App\Services\Telegram\Handlers;

use App\Models\Branch;
use App\Models\User;
use App\Models\WorkLog;
use App\Services\Telegram\KeyboardService;
use App\Services\Telegram\StateManager;
use App\Services\Telegram\TelegramProfileService;
use App\Services\Telegram\TelegramService;
use App\Services\Telegram\TextFormatter;
use Illuminate\Database\Eloquent\Collection;

class WorkJournalHandler
{
    public const STATE_AWAITING_TEXT = 'worklog_awaiting_text';

    public const STATE_AWAITING_ROOM = 'worklog_awaiting_room';

    public const STATE_AWAITING_NOTE = 'worklog_awaiting_note';

    public const MAX_DESCRIPTION_LENGTH = 1000;

    public const MAX_NOTES_LENGTH = 2000;

    public const MAX_ROOM_LENGTH = 50;

    private const OPEN_LIST_LIMIT = 20;

    private const MESSAGE_BUDGET = 3500;

    public function __construct(
        private TelegramService $telegram,
        private StateManager $stateManager,
        private KeyboardService $keyboard,
        private TelegramProfileService $profileService
    ) {}

    public function handleCallback(array $callbackQuery): void
    {
        $chatId = $callbackQuery['message']['chat']['id'];
        $userId = $callbackQuery['from']['id'];
        $messageId = $callbackQuery['message']['message_id'];
        $parts = explode(':', $callbackQuery['data'] ?? '');

        $admin = $this->resolveAdmin($chatId, $userId, $messageId);
        if (! $admin) {
            return;
        }

        $logId = (int) ($parts[1] ?? 0);

        match ($parts[0]) {
            'worklog_new' => $this->showStatusChoice($chatId, $userId, $messageId),
            'worklog_start' => $this->startEntry($chatId, $userId, $parts[1] ?? '', $messageId),
            'worklog_open' => $this->showOpenList($chatId, $admin, $messageId),
            'worklog_today' => $this->showToday($chatId, $messageId),
            'worklog_view' => $this->showEntry($chatId, $userId, $admin, $logId, $messageId),
            'worklog_complete' => $this->completeEntry($chatId, $admin, $logId, ($parts[2] ?? '') === 'list', $messageId),
            'worklog_place' => $this->showBranchChoice($chatId, $userId, $admin, $logId, $messageId),
            'worklog_branch' => $this->selectBranch($chatId, $userId, $admin, $logId, (int) ($parts[2] ?? 0), $messageId),
            'worklog_note' => $this->askNote($chatId, $userId, $admin, $logId, $messageId),
            default => $this->showStatusChoice($chatId, $userId, $messageId),
        };
    }

    /**
     * Entry point for /done and /doing: saves at once when text is given, otherwise asks for it.
     */
    public function handleQuickCommand(int $chatId, int $userId, string $status, string $text): void
    {
        $admin = $this->resolveAdmin($chatId, $userId);
        if (! $admin) {
            return;
        }

        if (trim($text) === '') {
            $this->startEntry($chatId, $userId, $status === WorkLog::STATUS_DONE ? 'done' : 'doing');

            return;
        }

        $this->stateManager->setUserState($userId, self::STATE_AWAITING_TEXT, ['status' => $status]);
        $this->handleTextInput($chatId, $userId, $text);
    }

    public function sendOpenList(int $chatId, int $userId): void
    {
        $admin = $this->resolveAdmin($chatId, $userId);
        if ($admin) {
            $this->stateManager->clearUserState($userId);
            $this->showOpenList($chatId, $admin);
        }
    }

    public function sendToday(int $chatId, int $userId): void
    {
        if ($this->resolveAdmin($chatId, $userId)) {
            $this->stateManager->clearUserState($userId);
            $this->showToday($chatId);
        }
    }

    public function handleTextInput(int $chatId, int $userId, string $text): void
    {
        $admin = $this->resolveAdmin($chatId, $userId);
        if (! $admin) {
            return;
        }

        $description = $this->validatedText($chatId, $text, self::MAX_DESCRIPTION_LENGTH, 'Опис роботи');
        if ($description === null) {
            return;
        }

        $state = $this->stateManager->getUserState($userId);
        $isDone = ($state['temp_data']['status'] ?? WorkLog::STATUS_DONE) !== WorkLog::STATUS_IN_PROGRESS;

        $log = WorkLog::query()->create([
            'work_type' => 'manual',
            'description' => $description,
            'performed_at' => today(),
            'user_id' => $admin->id,
            'source' => 'telegram',
            'status' => $isDone ? WorkLog::STATUS_DONE : WorkLog::STATUS_IN_PROGRESS,
            'completed_at' => $isDone ? now() : null,
        ]);

        $this->stateManager->clearUserState($userId);

        $headline = $isDone ? '✅ <b>Записано в журнал: виконано</b>' : '⏳ <b>Записано в журнал: в процесі</b>';
        $this->renderEntry($chatId, $admin, $log, $headline);
    }

    public function handleRoomInput(int $chatId, int $userId, string $text): void
    {
        $admin = $this->resolveAdmin($chatId, $userId);
        if (! $admin) {
            return;
        }

        $log = $this->ownedLogFromState($chatId, $userId, $admin);
        if (! $log) {
            return;
        }

        $room = $this->validatedText($chatId, $text, self::MAX_ROOM_LENGTH, 'Номер кабінету');
        if ($room === null) {
            return;
        }

        $log->room_number = $room;
        $log->save();

        $this->stateManager->clearUserState($userId);
        $this->renderEntry($chatId, $admin, $log, '📍 <b>Місце збережено</b>');
    }

    public function handleNoteInput(int $chatId, int $userId, string $text): void
    {
        $admin = $this->resolveAdmin($chatId, $userId);
        if (! $admin) {
            return;
        }

        $log = $this->ownedLogFromState($chatId, $userId, $admin);
        if (! $log) {
            return;
        }

        $notes = $this->validatedText($chatId, $text, self::MAX_NOTES_LENGTH, 'Примітка');
        if ($notes === null) {
            return;
        }

        $log->notes = $notes;
        $log->save();

        $this->stateManager->clearUserState($userId);
        $this->renderEntry($chatId, $admin, $log, '💬 <b>Примітку збережено</b>');
    }

    private function showStatusChoice(int $chatId, int $userId, ?int $messageId = null): void
    {
        $this->stateManager->clearUserState($userId);

        $this->respond(
            $chatId,
            $messageId,
            "✍️ <b>Запис у журнал робіт</b>\n\nЩо записуємо?",
            $this->keyboard->getWorkLogStatusChoiceKeyboard()
        );
    }

    private function startEntry(int $chatId, int $userId, string $choice, ?int $messageId = null): void
    {
        $status = $choice === 'doing' ? WorkLog::STATUS_IN_PROGRESS : WorkLog::STATUS_DONE;
        $this->stateManager->setUserState($userId, self::STATE_AWAITING_TEXT, ['status' => $status]);

        $question = $status === WorkLog::STATUS_IN_PROGRESS
            ? '⏳ <b>Що ви зараз робите?</b>'
            : '✅ <b>Що ви зробили?</b>';

        $this->respond(
            $chatId,
            $messageId,
            $question."\n\nНапишіть одним повідомленням (до ".self::MAX_DESCRIPTION_LENGTH.' символів).',
            $this->keyboard->getCancelKeyboard()
        );
    }

    private function showOpenList(int $chatId, User $admin, ?int $messageId = null, ?string $notice = null): void
    {
        $total = WorkLog::query()->inProgress()->count();
        $logs = WorkLog::query()
            ->inProgress()
            ->with('user')
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$admin->id])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::OPEN_LIST_LIMIT)
            ->get();

        $text = ($notice ? $notice."\n\n" : '').'⏳ <b>Відкриті роботи</b>';

        if ($logs->isEmpty()) {
            $text .= "\n\nНемає робіт у процесі. 👍";
        } else {
            $text .= " ({$total})\n";
            $text .= $this->openListSection('Мої', $logs->where('user_id', $admin->id), false);
            $text .= $this->openListSection('Колег', $logs->where('user_id', '!=', $admin->id), true);

            if ($total > $logs->count()) {
                $text .= "\n\n… показано перші {$logs->count()}, решта — у журналі на сайті.";
            }

            $text .= "\n\nНатисніть кнопку, щоб завершити роботу.";
        }

        $this->respond($chatId, $messageId, $text, $this->keyboard->getOpenWorkLogsKeyboard($logs));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, WorkLog>  $logs
     */
    private function openListSection(string $title, $logs, bool $withAuthor): string
    {
        if ($logs->isEmpty()) {
            return '';
        }

        $section = "\n<b>{$title}:</b>";

        foreach ($logs as $log) {
            $section .= "\n• <b>#{$log->id}</b> ".TextFormatter::escape(TextFormatter::truncate($log->description, 100));
            $details = [];
            if ($withAuthor) {
                $details[] = '👤 '.$this->authorName($log);
            }
            $details[] = '🕒 '.$log->created_at->format('d.m H:i');
            $section .= "\n   ".implode(' · ', $details);
        }

        return $section."\n";
    }

    private function showToday(int $chatId, ?int $messageId = null): void
    {
        $logs = WorkLog::query()
            ->whereDate('performed_at', today())
            ->with(['user', 'branch'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $text = '📓 <b>Журнал за сьогодні</b> ('.today()->format('d.m.Y').')';

        if ($logs->isEmpty()) {
            $text .= "\n\nЗаписів ще немає.";
        } else {
            $text .= "\n".$this->todayLines($logs);
        }

        $this->respond($chatId, $messageId, $text, $this->keyboard->getWorkJournalBackKeyboard());
    }

    /**
     * @param  Collection<int, WorkLog>  $logs
     */
    private function todayLines(Collection $logs): string
    {
        $lines = '';
        $shown = 0;

        foreach ($logs as $log) {
            $line = "\n".($log->isInProgress() ? '⏳' : '✅').' <b>'.$log->created_at->format('H:i').'</b> · '.$this->authorName($log)
                ."\n".TextFormatter::escape(TextFormatter::truncate($log->description, 200));

            $place = $this->placeLine($log);
            if ($place !== null) {
                $line .= "\n".$place;
            }

            if (mb_strlen($lines) + mb_strlen($line) > self::MESSAGE_BUDGET) {
                break;
            }

            $lines .= $line."\n";
            $shown++;
        }

        if ($shown < $logs->count()) {
            $lines .= "\n… і ще ".($logs->count() - $shown).' — дивіться журнал на сайті.';
        }

        return $lines;
    }

    private function showEntry(int $chatId, int $userId, User $admin, int $logId, ?int $messageId = null): void
    {
        $this->stateManager->clearUserState($userId);

        $log = WorkLog::query()->find($logId);
        if (! $log) {
            $this->respond($chatId, $messageId, '❌ Запис не знайдено.', $this->keyboard->getWorkJournalBackKeyboard());

            return;
        }

        $this->renderEntry($chatId, $admin, $log, '📝 <b>Запис журналу</b>', $messageId);
    }

    private function completeEntry(int $chatId, User $admin, int $logId, bool $fromList, int $messageId): void
    {
        $log = WorkLog::query()->find($logId);

        if (! $log) {
            $notice = '❌ Запис не знайдено — можливо, його видалили.';
        } elseif (! $log->isInProgress()) {
            $notice = "ℹ️ Роботу #{$log->id} вже завершено раніше.";
        } else {
            $log->markDone();
            $notice = "✅ Роботу #{$log->id} завершено.";
        }

        if ($fromList || ! $log) {
            $this->showOpenList($chatId, $admin, $messageId, $notice);

            return;
        }

        $this->renderEntry($chatId, $admin, $log, $notice, $messageId);
    }

    private function showBranchChoice(int $chatId, int $userId, User $admin, int $logId, int $messageId): void
    {
        $this->stateManager->clearUserState($userId);

        $log = $this->ownedLog($chatId, $admin, $logId, $messageId);
        if (! $log) {
            return;
        }

        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get();
        if ($branches->isEmpty()) {
            $this->renderEntry($chatId, $admin, $log, '❌ Немає активних філіалів.', $messageId);

            return;
        }

        $this->respond(
            $chatId,
            $messageId,
            "📍 <b>Оберіть філіал для запису #{$log->id}:</b>",
            $this->keyboard->getWorkLogBranchesKeyboard($log->id, $branches)
        );
    }

    private function selectBranch(int $chatId, int $userId, User $admin, int $logId, int $branchId, int $messageId): void
    {
        $log = $this->ownedLog($chatId, $admin, $logId, $messageId);
        if (! $log) {
            return;
        }

        $branch = Branch::query()->where('is_active', true)->find($branchId);
        if (! $branch) {
            $this->renderEntry($chatId, $admin, $log, '❌ Філіал не знайдено.', $messageId);

            return;
        }

        $log->branch_id = $branch->id;
        $log->save();

        $this->stateManager->setUserState($userId, self::STATE_AWAITING_ROOM, ['log_id' => $log->id]);

        $this->respond(
            $chatId,
            $messageId,
            '📍 Філіал: <b>'.TextFormatter::escape($branch->name)."</b>\n\nНапишіть номер кабінету або натисніть «Без кабінету».",
            $this->keyboard->getWorkLogSkipRoomKeyboard($log->id)
        );
    }

    private function askNote(int $chatId, int $userId, User $admin, int $logId, int $messageId): void
    {
        $log = $this->ownedLog($chatId, $admin, $logId, $messageId);
        if (! $log) {
            return;
        }

        $this->stateManager->setUserState($userId, self::STATE_AWAITING_NOTE, ['log_id' => $log->id]);

        $this->respond(
            $chatId,
            $messageId,
            "💬 <b>Примітка до запису #{$log->id}</b>\n\nНапишіть текст примітки (до ".self::MAX_NOTES_LENGTH.' символів).',
            $this->keyboard->getWorkLogSkipInputKeyboard($log->id)
        );
    }

    private function renderEntry(int $chatId, User $admin, WorkLog $log, string $headline, ?int $messageId = null): void
    {
        $log->loadMissing(['user', 'branch']);

        $text = $headline."\n\n";
        $text .= "<b>#{$log->id}</b> ".($log->isInProgress() ? '⏳' : '✅').' '.$log->getStatusLabel()."\n";
        $text .= TextFormatter::escape($log->description)."\n";

        $place = $this->placeLine($log);
        if ($place !== null) {
            $text .= $place."\n";
        }

        if ($log->notes) {
            $text .= '💬 '.TextFormatter::escape(TextFormatter::truncate($log->notes, 500))."\n";
        }

        $text .= '👤 '.$this->authorName($log).' · 🕒 '.$log->created_at->format('d.m.Y H:i');

        $this->respond(
            $chatId,
            $messageId,
            $text,
            $this->keyboard->getWorkLogEntryKeyboard($log, (int) $log->user_id === (int) $admin->id)
        );
    }

    private function placeLine(WorkLog $log): ?string
    {
        $parts = [];

        if ($log->branch) {
            $parts[] = TextFormatter::escape($log->branch->name);
        }

        if ($log->room_number !== null && $log->room_number !== '') {
            $parts[] = 'каб. '.TextFormatter::escape($log->room_number);
        }

        return $parts === [] ? null : '📍 '.implode(', ', $parts);
    }

    private function authorName(WorkLog $log): string
    {
        return TextFormatter::escape(TextFormatter::truncate($log->user?->name ?? 'Невідомо', 60));
    }

    /**
     * Only the author of an entry may attach a place or a note to it.
     */
    private function ownedLog(int $chatId, User $admin, int $logId, ?int $messageId = null): ?WorkLog
    {
        $log = WorkLog::query()->find($logId);

        if (! $log) {
            $this->respond($chatId, $messageId, '❌ Запис не знайдено.', $this->keyboard->getWorkJournalBackKeyboard());

            return null;
        }

        if ((int) $log->user_id !== (int) $admin->id) {
            $this->respond($chatId, $messageId, '❌ Доповнювати запис може лише його автор.', $this->keyboard->getWorkJournalBackKeyboard());

            return null;
        }

        return $log;
    }

    private function ownedLogFromState(int $chatId, int $userId, User $admin): ?WorkLog
    {
        $state = $this->stateManager->getUserState($userId);
        $log = $this->ownedLog($chatId, $admin, (int) ($state['temp_data']['log_id'] ?? 0));

        if (! $log) {
            $this->stateManager->clearUserState($userId);
        }

        return $log;
    }

    /**
     * Returns the trimmed text, or null after telling the user what is wrong (the state is kept so they can retry).
     */
    private function validatedText(int $chatId, string $text, int $maxLength, string $label): ?string
    {
        $text = trim($text);

        if ($text === '') {
            $this->telegram->sendMessage(
                $chatId,
                "❌ {$label}: текст порожній. Надішліть текстове повідомлення або скасуйте дію.",
                $this->keyboard->getCancelKeyboard()
            );

            return null;
        }

        $length = mb_strlen($text);
        if ($length > $maxLength) {
            $this->telegram->sendMessage(
                $chatId,
                "❌ {$label}: задовго — {$length} символів, максимум {$maxLength}. Скоротіть і надішліть ще раз.",
                $this->keyboard->getCancelKeyboard()
            );

            return null;
        }

        return $text;
    }

    private function resolveAdmin(int $chatId, int $userId, ?int $messageId = null): ?User
    {
        $admin = $this->profileService->findCrmAdmin($userId);

        if (! $admin) {
            $state = $this->stateManager->getUserState($userId);
            if (str_starts_with((string) ($state['state'] ?? ''), 'worklog_')) {
                $this->stateManager->clearUserState($userId);
            }

            $this->respond($chatId, $messageId, TelegramProfileService::CRM_ADMIN_ONLY_MESSAGE);
        }

        return $admin;
    }

    private function respond(int $chatId, ?int $messageId, string $text, ?array $keyboard = null): void
    {
        if ($messageId) {
            $this->telegram->editMessageSafe($chatId, $messageId, $text, $keyboard);

            return;
        }

        $this->telegram->sendMessage($chatId, $text, $keyboard);
    }
}
