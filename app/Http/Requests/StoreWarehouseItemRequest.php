<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreWarehouseItemRequest extends WarehouseActionRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'equipment_type' => ['required', 'string', 'max:255'],
            'full_name' => ['nullable', 'string'],
            'inventory_number' => ['required', 'string', 'max:255', Rule::unique('room_inventory', 'inventory_number')],
            'notes' => ['nullable', 'string'],
            'unit' => ['required', 'string', 'max:20'],
            'quantity' => ['required', 'integer', 'min:0'],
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
            'quantity.required' => 'Вкажіть кількість',
            'quantity.integer' => 'Кількість має бути цілим числом',
            'quantity.min' => 'Кількість не може бути від\'ємною',
            'min_quantity.required' => 'Вкажіть мінімальний залишок',
            'min_quantity.integer' => 'Мінімальний залишок має бути цілим числом',
            'min_quantity.min' => 'Мінімальний залишок не може бути від\'ємним',
            'price.numeric' => 'Ціна має бути числом',
            'price.min' => 'Ціна не може бути від\'ємною',
            'category.in' => 'Оберіть категорію зі списку',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->redirector->getUrlGenerator()->previous(route('warehouse.create'));
    }
}
