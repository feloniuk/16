<?php

namespace App\Http\Requests;

use App\Models\AdminNote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminNoteRequest extends FormRequest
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
            'body' => ['required', 'string', 'max:4000'],
            'visibility' => ['required', Rule::in([AdminNote::VISIBILITY_PERSONAL, AdminNote::VISIBILITY_SHARED])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'Введіть текст нотатки',
            'body.string' => 'Текст нотатки має бути рядком',
            'body.max' => 'Нотатка не може бути довшою за 4000 символів',
            'visibility.required' => 'Оберіть видимість нотатки',
            'visibility.in' => 'Невірна видимість нотатки',
        ];
    }
}
