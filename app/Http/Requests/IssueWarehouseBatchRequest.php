<?php

namespace App\Http\Requests;

class IssueWarehouseBatchRequest extends WarehouseActionRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'destination_branch_id' => ['required', 'exists:branches,id'],
            'destination_room_number' => ['required', 'string', 'max:50'],
            'issued_to' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_id' => ['required', 'integer', 'exists:room_inventory,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'replace_old_item_id' => ['nullable', 'integer', 'exists:room_inventory,id'],
            'replace_action' => ['nullable', 'in:repair,transfer,warehouse'],
            'replace_to_branch_id' => ['required_if:replace_action,transfer', 'exists:branches,id'],
            'replace_to_room_number' => ['required_if:replace_action,transfer', 'string', 'max:50'],
            'replace_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'destination_branch_id.required' => 'Оберіть філію призначення',
            'destination_branch_id.exists' => 'Обрану філію призначення не знайдено',
            'destination_room_number.required' => 'Вкажіть кабінет призначення',
            'destination_room_number.max' => 'Номер кабінету не може бути довшим за 50 символів',
            'issued_to.max' => 'Поле "Кому видано" не може бути довшим за 255 символів',
            'items.required' => 'Додайте хоча б одну позицію для видачі',
            'items.array' => 'Некоректний список позицій',
            'items.min' => 'Додайте хоча б одну позицію для видачі',
            'items.*.inventory_id.required' => 'Не вказано позицію складу',
            'items.*.inventory_id.integer' => 'Некоректна позиція складу',
            'items.*.inventory_id.exists' => 'Позицію складу не знайдено',
            'items.*.quantity.required' => 'Вкажіть кількість',
            'items.*.quantity.integer' => 'Кількість має бути цілим числом',
            'items.*.quantity.min' => 'Кількість має бути не менше 1',
            'replace_old_item_id.integer' => 'Некоректне обладнання для заміни',
            'replace_old_item_id.exists' => 'Обладнання для заміни не знайдено',
            'replace_action.in' => 'Некоректна дія зі старим обладнанням',
            'replace_to_branch_id.required_if' => 'Оберіть філію, куди перемістити старе обладнання',
            'replace_to_branch_id.exists' => 'Філію для переміщення не знайдено',
            'replace_to_room_number.required_if' => 'Вкажіть кабінет, куди перемістити старе обладнання',
            'replace_to_room_number.max' => 'Номер кабінету не може бути довшим за 50 символів',
            'replace_note.max' => 'Примітка не може бути довшою за 500 символів',
        ];
    }
}
