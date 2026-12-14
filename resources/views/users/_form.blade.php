@php($editing = isset($user))

<div>
    <label for="name" class="mb-1 block text-sm font-medium text-gray-700">Ім'я</label>
    <input type="text" name="name" id="name" value="{{ old('name', $user->name ?? '') }}" required
           class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
    @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
</div>

<div>
    <label for="email" class="mb-1 block text-sm font-medium text-gray-700">Email (логін)</label>
    <input type="email" name="email" id="email" value="{{ old('email', $user->email ?? '') }}" required autocomplete="off"
           class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
    @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
</div>

<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div>
        <label for="role" class="mb-1 block text-sm font-medium text-gray-700">Роль</label>
        <select name="role" id="role" required class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            @foreach($roles as $value => $label)
                <option value="{{ $value }}" @selected(old('role', $user->role ?? 'warehouse_keeper') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('role')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="telegram_id" class="mb-1 block text-sm font-medium text-gray-700">Telegram ID (необов'язково)</label>
        <input type="text" inputmode="numeric" name="telegram_id" id="telegram_id" value="{{ old('telegram_id', $user->telegram_id ?? '') }}"
               class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
        <p class="mt-1 text-xs text-gray-500">Числовий ID з Telegram. Потрібен адміністраторам для роботи з ботом.</p>
        @error('telegram_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>
</div>

<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div>
        <label for="password" class="mb-1 block text-sm font-medium text-gray-700">{{ $editing ? 'Новий пароль' : 'Пароль' }}</label>
        <input type="password" name="password" id="password" autocomplete="new-password" @required(! $editing)
               class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
        @if($editing)
            <p class="mt-1 text-xs text-gray-500">Залиште порожнім, щоб не змінювати.</p>
        @endif
        @error('password')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="password_confirmation" class="mb-1 block text-sm font-medium text-gray-700">Повторіть пароль</label>
        <input type="password" name="password_confirmation" id="password_confirmation" autocomplete="new-password" @required(! $editing)
               class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
    </div>
</div>

<input type="hidden" name="is_active" value="0">
<label class="flex items-center gap-2 text-sm text-gray-700">
    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active ?? true)) class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
    Активний (може входити в систему)
</label>
