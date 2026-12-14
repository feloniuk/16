<?php

namespace App\Http\Requests;

use App\Http\Controllers\WarehouseController;
use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('branches', 'name')->ignore($this->route('branch'))],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Вкажіть назву філії',
            'name.string' => 'Назва філії має бути текстом',
            'name.max' => 'Назва філії не може бути довшою за 255 символів',
            'name.unique' => 'Філія з такою назвою вже існує',
            'is_active.boolean' => 'Некоректне значення статусу філії',
        ];
    }

    /**
     * The reserved warehouse branch holds the whole stock, so it can be renamed but never deactivated.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $branch = $this->route('branch');

                if (! $branch instanceof Branch || $validator->errors()->has('is_active')) {
                    return;
                }

                if ($branch->id === WarehouseController::WAREHOUSE_BRANCH_ID && $this->has('is_active') && ! $this->boolean('is_active')) {
                    $validator->errors()->add('is_active', 'Філію складу не можна деактивувати');
                }
            },
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->redirector->getUrlGenerator()->previous(route('branches.edit', $this->route('branch')));
    }
}
