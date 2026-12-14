<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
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
        $userId = $this->route('user')->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($userId)],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'role' => ['required', Rule::in(User::ROLES)],
            'telegram_id' => ['nullable', 'integer', 'min:1', Rule::unique(User::class)->ignore($userId)],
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
            'password.confirmed' => 'Паролі не збігаються',
            'role.required' => 'Оберіть роль',
            'role.in' => 'Невідома роль',
            'telegram_id.integer' => 'Telegram ID має бути числом',
            'telegram_id.unique' => "Цей Telegram ID вже прив'язаний до іншого облікового запису",
        ];
    }
}
