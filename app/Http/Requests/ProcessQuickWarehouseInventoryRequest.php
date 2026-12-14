<?php

namespace App\Http\Requests;

use App\Services\WarehouseStockTakeService;
use Illuminate\Validation\Validator;

class ProcessQuickWarehouseInventoryRequest extends WarehouseInventoryRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...$this->transportRules(),
            ...$this->countLineRules(),
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.system_quantity' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->commonMessages(),
            'items.*.system_quantity.integer' => 'Некоректний залишок за обліком',
        ];
    }

    protected function validateItems(Validator $validator): void
    {
        $ids = array_map(fn (array $line): int => (int) $line['id'], $this->input('items', []));

        if (count($ids) !== count(array_unique($ids))) {
            $validator->errors()->add('items', 'Одну позицію вказано двічі: оновіть сторінку та повторіть підрахунок');

            return;
        }

        $missing = array_flip(app(WarehouseStockTakeService::class)->missingStockIds($ids));

        foreach ($ids as $index => $id) {
            if (isset($missing[$id])) {
                $validator->errors()->add("items.{$index}.id", 'Позицію не знайдено: оновіть сторінку');
            }
        }
    }
}
