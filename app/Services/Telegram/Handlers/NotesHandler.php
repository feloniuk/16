<?php

namespace App\Services\Telegram\Handlers;

use App\Models\AdminNote;
use App\Models\User;
use App\Services\Telegram\KeyboardService;
use App\Services\Telegram\StateManager;
use App\Services\Telegram\TelegramProfileService;
use App\Services\Telegram\TelegramService;
use App\Services\Telegram\TextFormatter;
use Illuminate\Database\Eloquent\Builder;

class NotesHandler
{
    public const STATE_AWAITING_TEXT = 'note_awaiting_text';

    public const MAX_BODY_LENGTH = 4000;

    public const PER_PAGE = 5;

    private const BODY_CHUNK_SIZE = 3800;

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

        $noteId = (int) ($parts[1] ?? 0);

        match ($parts[0]) {
            'note_menu' => $this->showMenu($chatId, $userId, $messageId),
            'note_new' => $this->showVisibilityChoice($chatId, $userId, $messageId),
            'note_start' => $this->startNote($chatId, $userId, $parts[1] ?? '', $messageId),
            'note_list' => $this->showList($chatId, $userId, $admin, $parts[1] ?? '', (int) ($parts[2] ?? 1), $messageId),
            'note_view' => $this->showNote($chatId, $userId, $admin, $noteId, $messageId),
            'note_toggle' => $this->toggleVisibility($chatId, $userId, $admin, $noteId, $messageId),
            'note_delete' => $this->confirmDelete($chatId, $userId, $admin, $noteId, $messageId),
            'note_delete_yes' => $this->deleteNote($chatId, $userId, $admin, $noteId, $messageId),
            default => $this->showMenu($chatId, $userId, $messageId),
        };
    }

    /**
     * Entry point for /notes.
     */
    public function sendMenu(int $chatId, int $userId): void
    {
        if ($this->resolveAdmin($chatId, $userId)) {
            $this->showMenu($chatId, $userId);
        }
    }

    /**
     * Entry point for /note: saves a personal note at once when text is given, otherwise starts the flow.
     */
    public function handleQuickCommand(int $chatId, int $userId, string $text): void
    {
        if (! $this->resolveAdmin($chatId, $userId)) {
            return;
        }

        if (trim($text) === '') {
            $this->showVisibilityChoice($chatId, $userId);

            return;
        }

        $this->stateManager->setUserState($userId, self::STATE_AWAITING_TEXT, ['visibility' => AdminNote::VISIBILITY_PERSONAL]);
        $this->handleTextInput($chatId, $userId, $text);
    }

    public function handleTextInput(int $chatId, int $userId, string $text): void
    {
        $admin = $this->resolveAdmin($chatId, $userId);
        if (! $admin) {
            return;
        }

        $body = trim($text);

        if ($body === '') {
            $this->telegram->sendMessage(
                $chatId,
                '❌ Нотатка порожня. Надішліть текстове повідомлення або скасуйте дію.',
                $this->keyboard->getCancelKeyboard()
            );

            return;
        }

        $length = mb_strlen($body);
        if ($length > self::MAX_BODY_LENGTH) {
            $this->telegram->sendMessage(
                $chatId,
                "❌ Нотатка задовга — {$length} символів, максимум ".self::MAX_BODY_LENGTH.'. Скоротіть і надішліть ще раз.',
                $this->keyboard->getCancelKeyboard()
            );

            return;
        }

        $state = $this->stateManager->getUserState($userId);
        $visibility = ($state['temp_data']['visibility'] ?? null) === AdminNote::VISIBILITY_SHARED
            ? AdminNote::VISIBILITY_SHARED
            : AdminNote::VISIBILITY_PERSONAL;

        $note = AdminNote::query()->create([
            'user_id' => $admin->id,
            'body' => $body,
            'visibility' => $visibility,
            'source' => 'telegram',
        ]);

        $this->stateManager->clearUserState($userId);

        $this->telegram->sendMessage(
            $chatId,
            "✅ <b>Нотатку #{$note->id} збережено</b> · ".$this->visibilityLabel($note)."\n\n"
                .TextFormatter::escape(TextFormatter::truncate($note->body, 300)),
            $this->keyboard->getNoteSavedKeyboard($note->id)
        );
    }

    private function showMenu(int $chatId, int $userId, ?int $messageId = null): void
    {
        $this->stateManager->clearUserState($userId);

        $this->respond(
            $chatId,
            $messageId,
            "🗒 <b>Нотатки</b>\n\nОсобисті бачите лише ви, спільні — всі адміністратори.",
            $this->keyboard->getNotesMenuKeyboard()
        );
    }

    private function showVisibilityChoice(int $chatId, int $userId, ?int $messageId = null): void
    {
        $this->stateManager->clearUserState($userId);

        $this->respond(
            $chatId,
            $messageId,
            "➕ <b>Нова нотатка</b>\n\nДля кого вона?",
            $this->keyboard->getNoteVisibilityChoiceKeyboard()
        );
    }

    private function startNote(int $chatId, int $userId, string $visibility, int $messageId): void
    {
        $visibility = $visibility === AdminNote::VISIBILITY_SHARED
            ? AdminNote::VISIBILITY_SHARED
            : AdminNote::VISIBILITY_PERSONAL;

        $this->stateManager->setUserState($userId, self::STATE_AWAITING_TEXT, ['visibility' => $visibility]);

        $kind = $visibility === AdminNote::VISIBILITY_SHARED ? '👥 <b>Спільна нотатка</b>' : '🔒 <b>Особиста нотатка</b>';

        $this->respond(
            $chatId,
            $messageId,
            $kind."\n\nНапишіть текст одним повідомленням (до ".self::MAX_BODY_LENGTH.' символів).',
            $this->keyboard->getCancelKeyboard()
        );
    }

    private function showList(int $chatId, int $userId, User $admin, string $scope, int $page, ?int $messageId = null, ?string $notice = null): void
    {
        $this->stateManager->clearUserState($userId);

        $scope = $scope === AdminNote::VISIBILITY_SHARED ? AdminNote::VISIBILITY_SHARED : AdminNote::VISIBILITY_PERSONAL;
        $query = $this->listQuery($admin, $scope);

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $lastPage);

        $notes = $query
            ->with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->forPage($page, self::PER_PAGE)
            ->get();

        $title = $scope === AdminNote::VISIBILITY_SHARED ? '👥 <b>Спільні нотатки</b>' : '👤 <b>Мої особисті нотатки</b>';
        $text = ($notice ? $notice."\n\n" : '').$title;

        if ($notes->isEmpty()) {
            $text .= "\n\nТут поки порожньо.";
        } else {
            $text .= " ({$total}) · стор. {$page}/{$lastPage}\n";

            foreach ($notes as $index => $note) {
                $number = ($page - 1) * self::PER_PAGE + $index + 1;
                $meta = $note->created_at->format('d.m.Y H:i');
                if ($scope === AdminNote::VISIBILITY_SHARED) {
                    $meta .= ' · '.$this->authorName($note);
                }

                $text .= "\n<b>{$number}.</b> {$meta}\n".TextFormatter::escape(TextFormatter::truncate($note->body, 150))."\n";
            }
        }

        $this->respond($chatId, $messageId, $text, $this->keyboard->getNotesListKeyboard($notes, $scope, $page, $lastPage));
    }

    private function showNote(int $chatId, int $userId, User $admin, int $noteId, ?int $messageId = null, ?string $notice = null): void
    {
        $this->stateManager->clearUserState($userId);

        $note = $this->findVisibleNote($admin, $noteId);
        if (! $note) {
            $this->respondNotFound($chatId, $messageId);

            return;
        }

        $header = ($notice ? $notice."\n\n" : '')
            ."🗒 <b>Нотатка #{$note->id}</b> · ".$this->visibilityLabel($note)."\n"
            .'👤 '.$this->authorName($note).' · 📅 '.$note->created_at->format('d.m.Y H:i')."\n\n";

        $chunks = TextFormatter::splitEscaped($note->body, self::BODY_CHUNK_SIZE);
        $keyboard = $this->keyboard->getNoteViewKeyboard($note, $this->isAuthor($admin, $note));
        $lastIndex = count($chunks) - 1;

        foreach ($chunks as $index => $chunk) {
            $chunkKeyboard = $index === $lastIndex ? $keyboard : null;

            if ($index === 0) {
                $this->respond($chatId, $messageId, $header.$chunk, $chunkKeyboard);

                continue;
            }

            $this->telegram->sendMessage($chatId, $chunk, $chunkKeyboard);
        }
    }

    private function toggleVisibility(int $chatId, int $userId, User $admin, int $noteId, int $messageId): void
    {
        $note = $this->findVisibleNote($admin, $noteId);
        if (! $note) {
            $this->respondNotFound($chatId, $messageId);

            return;
        }

        if (! $this->isAuthor($admin, $note)) {
            $this->showNote($chatId, $userId, $admin, $note->id, $messageId, '❌ Змінювати нотатку може лише її автор.');

            return;
        }

        $note->visibility = $note->isShared() ? AdminNote::VISIBILITY_PERSONAL : AdminNote::VISIBILITY_SHARED;
        $note->save();

        $notice = $note->isShared() ? '👥 Нотатка тепер спільна.' : '🔒 Нотатка тепер особиста.';
        $this->showNote($chatId, $userId, $admin, $note->id, $messageId, $notice);
    }

    private function confirmDelete(int $chatId, int $userId, User $admin, int $noteId, int $messageId): void
    {
        $note = $this->findVisibleNote($admin, $noteId);
        if (! $note) {
            $this->respondNotFound($chatId, $messageId);

            return;
        }

        if (! $this->isAuthor($admin, $note)) {
            $this->showNote($chatId, $userId, $admin, $note->id, $messageId, '❌ Видалити нотатку може лише її автор.');

            return;
        }

        $this->respond(
            $chatId,
            $messageId,
            "🗑 <b>Видалити нотатку #{$note->id}?</b>\n\n".TextFormatter::escape(TextFormatter::truncate($note->body, 300))."\n\nЦю дію не можна скасувати.",
            $this->keyboard->getNoteDeleteConfirmKeyboard($note->id)
        );
    }

    private function deleteNote(int $chatId, int $userId, User $admin, int $noteId, int $messageId): void
    {
        $note = $this->findVisibleNote($admin, $noteId);
        if (! $note) {
            $this->respondNotFound($chatId, $messageId);

            return;
        }

        if (! $this->isAuthor($admin, $note)) {
            $this->showNote($chatId, $userId, $admin, $note->id, $messageId, '❌ Видалити нотатку може лише її автор.');

            return;
        }

        $scope = $note->visibility;
        $noteNumber = $note->id;
        $note->delete();

        $this->showList($chatId, $userId, $admin, $scope, 1, $messageId, "🗑 Нотатку #{$noteNumber} видалено.");
    }

    /**
     * The personal list never contains other people's notes; the shared list contains every shared note.
     */
    private function listQuery(User $admin, string $scope): Builder
    {
        $query = AdminNote::query()->visibleTo($admin);

        return $scope === AdminNote::VISIBILITY_SHARED
            ? $query->shared()
            : $query->personal()->where('user_id', $admin->id);
    }

    /**
     * Visibility is re-checked on every access so a guessed note id never exposes someone else's personal note.
     */
    private function findVisibleNote(User $admin, int $noteId): ?AdminNote
    {
        return AdminNote::query()->visibleTo($admin)->with('user')->find($noteId);
    }

    private function isAuthor(User $admin, AdminNote $note): bool
    {
        return (int) $note->user_id === (int) $admin->id;
    }

    private function visibilityLabel(AdminNote $note): string
    {
        return $note->isShared() ? '👥 Спільна' : '🔒 Особиста';
    }

    private function authorName(AdminNote $note): string
    {
        return TextFormatter::escape(TextFormatter::truncate($note->user?->name ?? 'Невідомо', 60));
    }

    private function respondNotFound(int $chatId, ?int $messageId): void
    {
        $this->respond($chatId, $messageId, '❌ Нотатку не знайдено.', $this->keyboard->getNotesMenuKeyboard());
    }

    private function resolveAdmin(int $chatId, int $userId, ?int $messageId = null): ?User
    {
        $admin = $this->profileService->findCrmAdmin($userId);

        if (! $admin) {
            $state = $this->stateManager->getUserState($userId);
            if (str_starts_with((string) ($state['state'] ?? ''), 'note_')) {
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
