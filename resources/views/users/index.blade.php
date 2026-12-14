@extends('layouts.app')

@section('title', 'Користувачі')

@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h2 class="text-lg font-semibold text-gray-900">Користувачі</h2>
    <a href="{{ route('users.create') }}" class="inline-flex items-center gap-2 rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
        <i class="bi bi-person-plus"></i>
        Додати користувача
    </a>
</div>

@if(session('temporary_password'))
    @php($temporary = session('temporary_password'))
    <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
        <div class="font-medium">Тимчасовий пароль для {{ $temporary['user'] }} ({{ $temporary['email'] }})</div>
        <div class="mt-1">
            <code class="rounded bg-white px-2 py-1 text-base">{{ $temporary['password'] }}</code>
        </div>
        <div class="mt-2 text-xs">Пароль показано лише один раз — передайте його користувачу, після входу його варто змінити у профілі.</div>
    </div>
@endif

<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div class="inline-flex rounded-md border border-gray-200 bg-white p-1 shadow-sm">
        <a href="{{ route('users.index') }}"
           class="rounded px-3 py-1.5 text-sm font-medium {{ $tab === 'users' ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-100' }}">
            Облікові записи CRM
            <span class="ml-1 text-xs opacity-80">{{ $users->count() }}</span>
        </a>
        <a href="{{ route('users.index', ['tab' => 'telegram']) }}"
           class="rounded px-3 py-1.5 text-sm font-medium {{ $tab === 'telegram' ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-100' }}">
            Telegram-користувачі
            <span class="ml-1 text-xs opacity-80">{{ $telegramProfiles->total() }}</span>
        </a>
    </div>

    <form method="GET" action="{{ route('users.index') }}" class="flex gap-2">
        @if($tab === 'telegram')
            <input type="hidden" name="tab" value="telegram">
        @endif
        <label for="search" class="sr-only">Пошук</label>
        <input type="search" name="search" id="search" value="{{ $search }}"
               placeholder="{{ $tab === 'telegram' ? "Ім'я, username або телефон" : "Ім'я або email" }}"
               class="w-56 rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
        <button type="submit" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
            <i class="bi bi-search"></i>
        </button>
    </form>
</div>

@if($tab === 'users')
    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm table-stack">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3">Користувач</th>
                    <th class="px-4 py-3">Роль</th>
                    <th class="px-4 py-3">Telegram</th>
                    <th class="px-4 py-3">Статус</th>
                    <th class="px-4 py-3 text-right">Дії</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($users as $user)
                    <tr class="{{ $user->is_active ? '' : 'bg-gray-50 text-gray-500' }}">
                        <td class="px-4 py-3 stack-title">
                            <div class="font-medium text-gray-900">
                                {{ $user->name }}
                                @if($user->is(auth()->user()))
                                    <span class="ml-1 rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-700">це ви</span>
                                @endif
                            </div>
                            <div class="text-xs text-gray-500">{{ $user->email }}</div>
                        </td>
                        <td class="px-4 py-3" data-label="Роль">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $user->role === 'admin' ? 'bg-purple-100 text-purple-700' : 'bg-gray-100 text-gray-700' }}">
                                {{ $user->getRoleLabel() }}
                            </span>
                        </td>
                        <td class="px-4 py-3" data-label="Telegram">
                            @if($user->telegram_id)
                                @include('partials.telegram-user-link', ['username' => $user->telegramProfile?->username, 'telegramId' => $user->telegram_id])
                            @else
                                <span class="text-xs text-gray-400">не прив'язано</span>
                            @endif
                        </td>
                        <td class="px-4 py-3" data-label="Статус">
                            @if($user->is_active)
                                <span class="inline-flex rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Активний</span>
                            @else
                                <span class="inline-flex rounded-full bg-gray-200 px-2 py-0.5 text-xs font-medium text-gray-600">Деактивований</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 stack-actions">
                            <div class="flex flex-wrap justify-end gap-2">
                                <a href="{{ route('users.edit', $user) }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                    <i class="bi bi-pencil"></i> Редагувати
                                </a>
                                <form method="POST" action="{{ route('users.reset-password', $user) }}"
                                      onsubmit="return confirm('Скинути пароль користувача {{ addslashes($user->name) }}? Старий пароль перестане діяти.')">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                        <i class="bi bi-key"></i> Скинути пароль
                                    </button>
                                </form>
                                @unless($user->is(auth()->user()))
                                    <form method="POST" action="{{ route('users.toggle-active', $user) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-md border px-3 py-1.5 text-xs font-medium {{ $user->is_active ? 'border-red-200 text-red-700 hover:bg-red-50' : 'border-green-200 text-green-700 hover:bg-green-50' }}">
                                            {{ $user->is_active ? 'Деактивувати' : 'Активувати' }}
                                        </button>
                                    </form>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-gray-500">Користувачів не знайдено</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@else
    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm table-stack">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3">Користувач бота</th>
                    <th class="px-4 py-3">Робоче місце</th>
                    <th class="px-4 py-3">Обліковий запис CRM</th>
                    <th class="px-4 py-3">Остання активність</th>
                    <th class="px-4 py-3 text-right">Доступ до бота</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($telegramProfiles as $profile)
                    @php($linkedUser = $linkedUsers->get($profile->telegram_user_id))
                    <tr class="{{ $profile->isBanned() ? 'bg-red-50' : '' }}">
                        <td class="px-4 py-3 stack-title">
                            <div class="font-medium text-gray-900">{{ $profile->getDisplayName() }}</div>
                            <div class="text-xs">
                                @include('partials.telegram-user-link', ['username' => $profile->username, 'telegramId' => $profile->telegram_user_id])
                                @if($profile->phone)
                                    <span class="ml-2 text-gray-500">{{ $profile->phone }}</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3 text-gray-700" data-label="Робоче місце">
                            @if($profile->defaultBranch)
                                {{ $profile->defaultBranch->name }}@if($profile->default_room_number), каб. {{ $profile->default_room_number }}@endif
                            @else
                                <span class="text-xs text-gray-400">не вказано</span>
                            @endif
                        </td>
                        <td class="px-4 py-3" data-label="Обліковий запис CRM">
                            @if($linkedUser)
                                <a href="{{ route('users.edit', $linkedUser) }}" class="text-blue-600 hover:underline">{{ $linkedUser->name }}</a>
                                <span class="text-xs text-gray-500">· {{ $linkedUser->getRoleLabel() }}</span>
                            @else
                                <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-700" data-label="Остання активність">
                            {{ $profile->last_interaction_at?->format('d.m.Y H:i') ?? '—' }}
                        </td>
                        <td class="px-4 py-3 stack-actions">
                            <div class="flex items-center justify-end gap-2">
                                @if($profile->isBanned())
                                    <span class="inline-flex rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Заблоковано</span>
                                @endif
                                <form method="POST" action="{{ route('telegram-profiles.toggle-ban', $profile) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded-md border px-3 py-1.5 text-xs font-medium {{ $profile->isBanned() ? 'border-green-200 text-green-700 hover:bg-green-50' : 'border-red-200 text-red-700 hover:bg-red-50' }}">
                                        {{ $profile->isBanned() ? 'Розблокувати' : 'Заблокувати' }}
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-gray-500">Користувачів бота не знайдено</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $telegramProfiles->links() }}
    </div>
@endif
@endsection
