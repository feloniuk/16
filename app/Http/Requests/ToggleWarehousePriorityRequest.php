<?php

namespace App\Http\Requests;

class ToggleWarehousePriorityRequest extends WarehouseActionRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'equipment_type' => ['required', 'string'],
            'is_priority' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'equipment_type.required' => 'Не вказано найменування',
            'is_priority.required' => 'Не вказано значення пріоритету',
            'is_priority.boolean' => 'Некоректне значення пріоритету',
        ];
    }
}
