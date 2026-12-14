@extends('layouts.app')

@section('title', $isAdmin ? 'Нотатки' : 'Спільні нотатки')

@section('content')
@if($isAdmin)
    <form method="POST" action="{{ route('admin-notes.store') }}" class="mb-6 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
        @csrf
        <label for="new_note_body" class="mb-1 block text-sm font-medium text-gray-700">Нова нотатка</label>
        <textarea name="body" id="new_note_body" rows="3" maxlength="4000" required
                  placeholder="Що потрібно запам'ятати?"
                  class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('note_id') ? '' : old('body') }}</textarea>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-x-4 gap-y-2 text-sm text-gray-700">
                <label class="inline-flex items-center gap-2">
                    <input type="radio" name="visibility" value="personal" @checked(old('note_id') || old('visibility', 'personal') === 'personal')
                           class="border-gray-300 text-blue-600 focus:ring-blue-500">
                    <span><i class="bi bi-lock"></i> Особиста</span>
                </label>
                <label class="inline-flex items-center gap-2">
                    <input type="radio" name="visibility" value="shared" @checked(! old('note_id') && old('visibility') === 'shared')
                           class="border-gray-300 text-blue-600 focus:ring-blue-500">
                    <span><i class="bi bi-people"></i> Спільна</span>
                </label>
            </div>
            <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 sm:w-auto">
                <i class="bi bi-plus"></i>
                Додати нотатку
            </button>
        </div>
        <p class="mt-2 text-xs text-gray-500">Особисті нотатки бачите лише ви. Спільні — усі адміністратори та директор.</p>
    </form>
@endif

<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    @if($isAdmin)
        <div class="inline-flex rounded-md border border-gray-200 bg-white p-1 shadow-sm">
            <a href="{{ route('admin-notes.index') }}"
               class="rounded px-3 py-1.5 text-sm font-medium {{ $tab === 'mine' ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-100' }}">
                Мої
            </a>
            <a href="{{ route('admin-notes.index', ['tab' => 'shared']) }}"
               class="rounded px-3 py-1.5 text-sm font-medium {{ $tab === 'shared' ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-100' }}">
                Спільні
            </a>
        </div>
    @else
        <p class="text-sm text-gray-500">Нотатки, якими поділилися адміністратори</p>
    @endif

    <form method="GET" action="{{ route('admin-notes.index') }}" class="flex w-full min-w-0 gap-2 sm:w-auto">
        @if($isAdmin && $tab === 'shared')
            <input type="hidden" name="tab" value="shared">
        @endif
        <label for="search" class="sr-only">Пошук</label>
        <input type="search" name="search" id="search" value="{{ $search }}" placeholder="Пошук у нотатках"
               class="w-full min-w-0 flex-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:w-56">
        <button type="submit" class="shrink-0 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" title="Шукати">
            <i class="bi bi-search"></i>
        </button>
        @if($search !== '')
            <a href="{{ route('admin-notes.index', $isAdmin && $tab === 'shared' ? ['tab' => 'shared'] : []) }}"
               class="shrink-0 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" title="Скинути">
                <i class="bi bi-x"></i>
            </a>
        @endif
    </form>
</div>

<div class="flex flex-col gap-3">
    @forelse($notes as $note)
        @php($isAuthor = $isAdmin && (int) $note->user_id === (int) auth()->id())
        @php($hasEditErrors = (int) old('note_id') === $note->id)
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm" x-data="{ editing: @js($hasEditErrors) }">
            <div class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500">
                <span class="min-w-0 break-words font-medium text-gray-900"><i class="bi bi-person"></i> {{ $note->user?->name ?? 'Невідомий автор' }}</span>
                <span>{{ $note->created_at?->format('d.m.Y H:i') }}</span>
                @if($note->visibility === 'shared')
                    <span class="inline-flex items-center gap-1 rounded-full bg-green-100 px-2 py-0.5 font-medium text-green-700"><i class="bi bi-people"></i> Спільна</span>
                @else
                    <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 font-medium text-gray-600"><i class="bi bi-lock"></i> Особиста</span>
                @endif
                @if($note->source === 'telegram')
                    <span class="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2 py-0.5 font-medium text-sky-700"><i class="bi bi-telegram"></i> Telegram</span>
                @endif
            </div>

            <div x-show="!editing" class="whitespace-pre-line break-words text-sm text-gray-800">{{ $note->body }}</div>

            @if($isAuthor)
                <form method="POST" action="{{ route('admin-notes.update', $note) }}" x-show="editing" x-cloak>
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="note_id" value="{{ $note->id }}">
                    <label for="note_body_{{ $note->id }}" class="sr-only">Текст нотатки</label>
                    <textarea name="body" id="note_body_{{ $note->id }}" rows="4" maxlength="4000" required
                              class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ $hasEditErrors ? old('body') : $note->body }}</textarea>
                    @php($currentVisibility = $hasEditErrors ? old('visibility', $note->visibility) : $note->visibility)
                    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-sm text-gray-700">
                        <label class="inline-flex items-center gap-2">
                            <input type="radio" name="visibility" value="personal" @checked($currentVisibility !== 'shared')
                                   class="border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span><i class="bi bi-lock"></i> Особиста</span>
                        </label>
                        <label class="inline-flex items-center gap-2">
                            <input type="radio" name="visibility" value="shared" @checked($currentVisibility === 'shared')
                                   class="border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span><i class="bi bi-people"></i> Спільна</span>
                        </label>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="submit" class="rounded-md bg-blue-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-blue-700">
                            <i class="bi bi-check"></i> Зберегти
                        </button>
                        <button type="button" @click="editing = false" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
                            Скасувати
                        </button>
                    </div>
                </form>

                <div class="mt-3 flex flex-wrap gap-2" x-show="!editing">
                    <button type="button" @click="editing = true" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
                        <i class="bi bi-pencil"></i> Редагувати
                    </button>
                    <form method="POST" action="{{ route('admin-notes.destroy', $note) }}" onsubmit="return confirm('Видалити цю нотатку?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-md border border-red-200 px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-50">
                            <i class="bi bi-trash"></i> Видалити
                        </button>
                    </form>
                </div>
            @endif
        </div>
    @empty
        <div class="rounded-lg border border-gray-200 bg-white p-6 text-center text-sm text-gray-500 shadow-sm">
            @if($search !== '')
                За запитом нічого не знайдено
            @elseif($tab === 'mine')
                У вас ще немає нотаток
            @else
                Спільних нотаток ще немає
            @endif
        </div>
    @endforelse
</div>

@if($notes->hasPages())
    <div class="mt-4 overflow-x-auto">
        {{ $notes->links() }}
    </div>
@endif
@endsection
