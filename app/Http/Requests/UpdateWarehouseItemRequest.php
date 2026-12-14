<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UpdateWarehouseItemRequest extends WarehouseItemActionRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'equipment_type' => ['required', 'string', 'max:255'],
            'full_name' => ['nullable', 'string'],
            'inventory_number' => [
                'required',
                'string',
                'max:255',
                Rule::unique('room_inventory', 'inventory_number')->ignore($this->route('item')),
            ],
            'notes' => ['nullable', 'string'],
            'unit' => ['required', 'string', 'max:20'],
            'min_quantity' => ['required', 'integer', 'min:0'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'category' => ['nullable', Rule::in(config('warehouse-categories'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'equipment_type.required' => 'Вкажіть найменування товару',
            'equipment_type.max' => 'Найменування не може бути довшим за 255 символів',
            'inventory_number.required' => 'Вкажіть код товару',
            'inventory_number.max' => 'Код товару не може бути довшим за 255 символів',
            'inventory_number.unique' => 'Товар з таким кодом вже існує',
            'unit.required' => 'Вкажіть одиницю виміру',
            'unit.max' => 'Одиниця виміру не може бути довшою за 20 символів',
            'min_quantity.required' => 'Вкажіть мінімальний залишок',
            'min_quantity.integer' => 'Мінімальний залишок має бути цілим числом',
            'min_quantity.min' => 'Мінімальний залишок не може бути від\'ємним',
            'price.numeric' => 'Ціна має бути числом',
            'price.min' => 'Ціна не може бути від\'ємною',
            'category.in' => 'Оберіть категорію зі списку',
        ];
    }

    protected function fallbackRouteName(): string
    {
        return 'warehouse.edit';
    }
}
