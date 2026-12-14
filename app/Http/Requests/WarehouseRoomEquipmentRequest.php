<?php

namespace App\Http\Requests;

class WarehouseRoomEquipmentRequest extends WarehouseActionRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'exists:branches,id'],
            'room_number' => ['required', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.required' => 'Не вказано філію',
            'branch_id.exists' => 'Філію не знайдено',
            'room_number.required' => 'Не вказано кабінет',
            'room_number.max' => 'Номер кабінету не може бути довшим за 50 символів',
        ];
    }
}
