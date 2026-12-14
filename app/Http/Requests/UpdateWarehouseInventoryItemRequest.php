<?php

namespace App\Http\Requests;

class UpdateWarehouseInventoryItemRequest extends WarehouseInventoryRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'actual_quantity' => ['required', 'integer', 'min:0', 'max:10000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'actual_quantity.required' => 'Вкажіть фактичну кількість',
            'actual_quantity.integer' => 'Фактична кількість має бути цілим числом',
            'actual_quantity.min' => 'Фактична кількість не може бути від\'ємною',
            'actual_quantity.max' => 'Фактична кількість завелика',
            'note.string' => 'Примітка має бути текстом',
            'note.max' => 'Примітка не може бути довшою за 500 символів',
        ];
    }
}
