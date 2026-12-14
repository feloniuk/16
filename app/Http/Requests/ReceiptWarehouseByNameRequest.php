<?php

namespace App\Http\Requests;

class ReceiptWarehouseByNameRequest extends WarehouseActionRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'equipment_type' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
            'document_number' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'equipment_type.required' => 'Не вказано найменування',
            'equipment_type.max' => 'Найменування не може бути довшим за 255 символів',
            'quantity.required' => 'Вкажіть кількість',
            'quantity.integer' => 'Кількість має бути цілим числом',
            'quantity.min' => 'Кількість має бути не менше 1',
            'note.max' => 'Примітка не може бути довшою за 500 символів',
            'document_number.max' => 'Номер документа не може бути довшим за 255 символів',
        ];
    }
}
