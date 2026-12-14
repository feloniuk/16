<?php

namespace App\Http\Requests;

class ArchiveWarehouseNameRequest extends WarehouseActionRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'equipment_type' => ['required', 'string', 'max:255'],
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
        ];
    }
}
