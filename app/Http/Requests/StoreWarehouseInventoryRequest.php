<?php

namespace App\Http\Requests;

use App\Services\WarehouseStockTakeService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWarehouseInventoryRequest extends WarehouseInventoryRequest
{
    public const SCOPE_SELECTED = 'selected';

    public const SCOPE_WAREHOUSE = 'warehouse';

    public const SCOPE_CATEGORY = 'category';

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->transportRules(),
            'inventory_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'scope' => ['nullable', Rule::in([self::SCOPE_SELECTED, self::SCOPE_WAREHOUSE, self::SCOPE_CATEGORY])],
            'category' => ['nullable', 'required_if:scope,'.self::SCOPE_CATEGORY, 'string', 'max:255'],
            'with_archived' => ['nullable', 'boolean'],
            'items' => [Rule::requiredIf(fn (): bool => $this->scope() === self::SCOPE_SELECTED), 'array', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->commonMessages(),
            'inventory_date.required' => 'Вкажіть дату проведення',
            'inventory_date.date' => 'Некоректна дата проведення',
            'scope.in' => 'Некоректний спосіб вибору позицій',
            'category.required_if' => 'Оберіть категорію складу',
            'category.max' => 'Назва категорії не може бути довшою за 255 символів',
            'with_archived.boolean' => 'Некоректне значення параметра архівних позицій',
        ];
    }

    public function scope(): string
    {
        $scope = $this->input('scope');

        return is_string($scope) && $scope !== '' ? $scope : self::SCOPE_SELECTED;
    }

    /**
     * Stock rows to count: the explicit selection, or the whole warehouse / one of its
     * categories resolved on the server (so no long list has to be posted).
     *
     * @return array<int, int>
     */
    public function stockIds(WarehouseStockTakeService $stockTake): array
    {
        $withArchivedEmpty = $this->boolean('with_archived');

        return match ($this->scope()) {
            self::SCOPE_WAREHOUSE => $stockTake->warehouseItemIds(null, $withArchivedEmpty),
            self::SCOPE_CATEGORY => $stockTake->warehouseItemIds((string) $this->validated('category'), $withArchivedEmpty),
            default => array_map('intval', array_values($this->validated('items') ?? [])),
        };
    }

    /**
     * The ids are checked here in one pass and one query per chunk: a per-element rule would
     * cost a query and a rule expansion for each of several thousand rows.
     */
    protected function validateItems(Validator $validator): void
    {
        if ($this->scope() !== self::SCOPE_SELECTED) {
            return;
        }

        $ids = [];

        foreach ($this->input('items', []) as $index => $id) {
            if (filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                $validator->errors()->add("items.{$index}", 'Некоректна позиція');

                continue;
            }

            $ids[$index] = (int) $id;
        }

        $missing = array_flip(app(WarehouseStockTakeService::class)->missingStockIds($ids));

        foreach ($ids as $index => $id) {
            if (isset($missing[$id])) {
                $validator->errors()->add("items.{$index}", 'Обрану позицію не знайдено: оновіть сторінку');
            }
        }
    }
}
