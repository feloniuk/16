<?php

namespace App\Http\Requests;

/**
 * Completing a stock-take may carry the counts still unsaved on the page, so they are
 * stored and applied in the same transaction instead of being lost.
 */
class CompleteWarehouseInventoryRequest extends WarehouseInventoryRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...$this->transportRules(),
            ...$this->countLineRules(),
            'items' => ['nullable', 'array'],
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
