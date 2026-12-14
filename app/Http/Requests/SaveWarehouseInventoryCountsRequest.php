<?php

namespace App\Http\Requests;

class SaveWarehouseInventoryCountsRequest extends WarehouseInventoryRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...$this->transportRules(),
            ...$this->countLineRules(),
            'items' => ['required', 'array', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->commonMessages();
    }
}
