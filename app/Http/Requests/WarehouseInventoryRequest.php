<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

/**
 * Base for the stock-take (інвентаризація складу) forms.
 *
 * Long lists travel as one JSON field (`items_json`) so a big stock-take does not hit PHP's
 * max_input_vars; a list that still arrives as separate inputs and reaches that limit, or
 * that is shorter than the page said it sent (`selected_count`), is refused instead of being
 * processed truncated.
 */
abstract class WarehouseInventoryRequest extends WarehouseActionRequest
{
    private const DEFAULT_INPUT_VARIABLE_LIMIT = 1000;

    private int $postedVariableCount = 0;

    protected function getRedirectUrl(): string
    {
        return $this->redirector->getUrlGenerator()->previous(route('warehouse-inventory.index'));
    }

    protected function prepareForValidation(): void
    {
        $posted = $this->request->all();
        $this->postedVariableCount = 0;
        array_walk_recursive($posted, function (): void {
            $this->postedVariableCount++;
        });

        $json = $this->input('items_json');

        if (is_string($json) && $json !== '') {
            $decoded = json_decode($json, true);

            if (is_array($decoded)) {
                $this->merge(['items' => $decoded]);
            }
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->looksTruncated()) {
                $validator->errors()->add('items', 'Сервер отримав не всі позиції: форма завелика. Нічого не збережено — оновіть сторінку та повторіть, або оберіть «Увесь склад» чи категорію замість ручного вибору.');

                return;
            }

            $itemErrors = array_filter(
                $validator->errors()->keys(),
                fn (string $key): bool => str_starts_with($key, 'items')
            );

            if ($itemErrors === [] && is_array($this->input('items'))) {
                $this->validateItems($validator);
            }
        });
    }

    /**
     * Checks that need the database; run only when the shape of the item list is valid.
     */
    protected function validateItems(Validator $validator): void {}

    /**
     * @return array<string, array<int, string>>
     */
    protected function transportRules(): array
    {
        return [
            'items_json' => ['nullable', 'json'],
            'selected_count' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * Rules of one counted line: {id, actual_quantity, note?}.
     *
     * @return array<string, array<int, string>>
     */
    protected function countLineRules(): array
    {
        return [
            'items.*.id' => ['required', 'integer', 'min:1'],
            'items.*.actual_quantity' => ['required', 'integer', 'min:0', 'max:10000000'],
            'items.*.note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function commonMessages(): array
    {
        return [
            'items_json.json' => 'Некоректний формат списку позицій',
            'selected_count.integer' => 'Некоректна кількість обраних позицій',
            'selected_count.min' => 'Некоректна кількість обраних позицій',
            'items.required' => 'Оберіть хоча б одну позицію',
            'items.array' => 'Некоректний список позицій',
            'items.min' => 'Оберіть хоча б одну позицію',
            'items.*.id.required' => 'Не вказано позицію',
            'items.*.id.integer' => 'Некоректна позиція',
            'items.*.id.min' => 'Некоректна позиція',
            'items.*.actual_quantity.required' => 'Вкажіть фактичну кількість',
            'items.*.actual_quantity.integer' => 'Фактична кількість має бути цілим числом',
            'items.*.actual_quantity.min' => 'Фактична кількість не може бути від\'ємною',
            'items.*.actual_quantity.max' => 'Фактична кількість завелика',
            'items.*.note.string' => 'Примітка має бути текстом',
            'items.*.note.max' => 'Примітка не може бути довшою за 500 символів',
            'notes.string' => 'Примітки мають бути текстом',
            'notes.max' => 'Примітки не можуть бути довшими за 5000 символів',
        ];
    }

    /**
     * Validated counted lines.
     *
     * @return array<int, array{id: int, actual_quantity: int, note?: string|null, system_quantity?: int|null}>
     */
    public function lines(): array
    {
        return array_values($this->validated('items') ?? []);
    }

    private function looksTruncated(): bool
    {
        $items = $this->input('items');
        $received = is_array($items) ? count($items) : 0;
        $declared = $this->input('selected_count');

        if (is_numeric($declared) && (int) $declared !== $received) {
            return true;
        }

        return ! $this->isJson() && $this->postedVariableCount >= $this->inputVariableLimit();
    }

    private function inputVariableLimit(): int
    {
        return (int) ini_get('max_input_vars') ?: self::DEFAULT_INPUT_VARIABLE_LIMIT;
    }
}
