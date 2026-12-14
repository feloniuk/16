<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\TelegramProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'telegram' ? 'telegram' : 'users';
        $search = trim((string) $request->query('search'));

        $users = User::query()
            ->with('telegramProfile')
            ->when($tab === 'users' && $search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $telegramProfiles = TelegramProfile::query()
            ->with('defaultBranch')
            ->when($tab === 'telegram' && $search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('username', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('last_interaction_at')
            ->paginate(30, ['*'], 'tg_page')
            ->withQueryString();

        $linkedUsers = User::query()
            ->whereIn('telegram_id', $telegramProfiles->pluck('telegram_user_id'))
            ->get()
            ->keyBy('telegram_id');

        return view('users.index', compact('users', 'telegramProfiles', 'linkedUsers', 'tab', 'search'));
    }

    public function create(): View
    {
        return view('users.create', ['roles' => $this->roleOptions()]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'telegram_id' => $data['telegram_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('users.index')->with('success', "Користувача {$data['name']} створено");
    }

    public function edit(User $user): View
    {
        return view('users.edit', ['user' => $user, 'roles' => $this->roleOptions()]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $isActive = $request->boolean('is_active');

        if ($user->is($request->user()) && ($data['role'] !== 'admin' || ! $isActive)) {
            return back()->withInput()->with('error', 'Не можна змінити роль або деактивувати власний обліковий запис');
        }

        if ($this->wouldRemoveLastAdmin($user, $data['role'], $isActive)) {
            return back()->withInput()->with('error', 'У системі має залишатися хоча б один активний адміністратор');
        }

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'telegram_id' => $data['telegram_id'] ?? null,
            'is_active' => $isActive,
        ]);

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        return redirect()->route('users.index')->with('success', "Користувача {$user->name} оновлено");
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'Не можна деактивувати власний обліковий запис');
        }

        if ($this->wouldRemoveLastAdmin($user, $user->role, ! $user->is_active)) {
            return back()->with('error', 'У системі має залишатися хоча б один активний адміністратор');
        }

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', $user->is_active
            ? "Користувача {$user->name} активовано"
            : "Користувача {$user->name} деактивовано");
    }

    public function resetPassword(User $user): RedirectResponse
    {
        $temporaryPassword = Str::password(12, symbols: false);

        $user->forceFill([
            'password' => Hash::make($temporaryPassword),
            'remember_token' => Str::random(60),
        ])->save();

        return back()
            ->with('success', "Пароль користувача {$user->name} скинуто")
            ->with('temporary_password', ['user' => $user->name, 'email' => $user->email, 'password' => $temporaryPassword]);
    }

    public function toggleTelegramBan(TelegramProfile $telegramProfile): RedirectResponse
    {
        $linkedAdmin = User::where('telegram_id', $telegramProfile->telegram_user_id)->where('role', 'admin')->exists();

        if ($linkedAdmin && ! $telegramProfile->isBanned()) {
            return back()->with('error', "Не можна заблокувати Telegram-профіль, прив'язаний до адміністратора");
        }

        $telegramProfile->update(['banned_at' => $telegramProfile->isBanned() ? null : now()]);

        return back()->with('success', $telegramProfile->isBanned()
            ? 'Доступ до бота заблоковано'
            : 'Доступ до бота відновлено');
    }

    private function wouldRemoveLastAdmin(User $user, string $newRole, bool $newIsActive): bool
    {
        $isActiveAdminNow = $user->role === 'admin' && $user->is_active;
        $staysActiveAdmin = $newRole === 'admin' && $newIsActive;

        if (! $isActiveAdminNow || $staysActiveAdmin) {
            return false;
        }

        return ! User::where('role', 'admin')
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->exists();
    }

    /**
     * @return array<string, string>
     */
    private function roleOptions(): array
    {
        return [
            'admin' => 'Адміністратор',
            'director' => 'Директор',
            'warehouse_keeper' => 'Комірник',
            'warehouse_manager' => 'Завідувач складу',
        ];
    }
}
