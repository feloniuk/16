<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['required', Rule::in(User::ROLES)],
            'telegram_id' => ['nullable', 'integer', 'min:1', Rule::unique(User::class)],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => "Вкажіть ім'я користувача",
            'email.required' => 'Вкажіть email',
            'email.email' => 'Невірний формат email',
            'email.unique' => 'Користувач з таким email вже існує',
            'password.required' => 'Вкажіть пароль',
            'password.confirmed' => 'Паролі не збігаються',
            'role.required' => 'Оберіть роль',
            'role.in' => 'Невідома роль',
            'telegram_id.integer' => 'Telegram ID має бути числом',
            'telegram_id.unique' => "Цей Telegram ID вже прив'язаний до іншого облікового запису",
        ];
    }
}
