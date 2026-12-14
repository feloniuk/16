<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseRequestRequest extends FormRequest
{
    public const ACTION_SAVE_DRAFT = 'save_draft';

    public const ACTION_SUBMIT = 'submit';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'action' => ['nullable', 'string', 'in:'.self::ACTION_SAVE_DRAFT.','.self::ACTION_SUBMIT],
            'description' => ['nullable', 'string'],
            'requested_date' => ['required', 'date', 'after_or_equal:today'],
            'print_month' => ['nullable', 'string', 'max:30'],
            'print_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_name' => ['required', 'string'],
            'items.*.item_code' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit' => ['required', 'string', 'max:20'],
            'items.*.estimated_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.category' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action.in' => 'Невідома дія з заявкою',
            'requested_date.required' => 'Вкажіть бажану дату',
            'requested_date.date' => 'Невірний формат дати',
            'requested_date.after_or_equal' => 'Дата не може бути в минулому',
            'print_month.max' => 'Місяць не може бути довшим за 30 символів',
            'print_year.integer' => 'Рік має бути числом',
            'print_year.min' => 'Рік не може бути меншим за 2000',
            'print_year.max' => 'Рік не може бути більшим за 2100',
            'items.required' => 'Додайте хоча б один товар',
            'items.array' => 'Невірний формат списку товарів',
            'items.min' => 'Додайте хоча б один товар',
            'items.*.item_name.required' => 'Вкажіть назву товару',
            'items.*.item_code.max' => 'Код товару не може бути довшим за 255 символів',
            'items.*.quantity.required' => 'Вкажіть кількість товару',
            'items.*.quantity.integer' => 'Кількість має бути цілим числом',
            'items.*.quantity.min' => 'Кількість має бути не менше 1',
            'items.*.unit.required' => 'Вкажіть одиницю виміру',
            'items.*.unit.max' => 'Одиниця виміру не може бути довшою за 20 символів',
            'items.*.estimated_price.numeric' => 'Ціна має бути числом',
            'items.*.estimated_price.min' => 'Ціна не може бути від\'ємною',
            'items.*.category.max' => 'Категорія не може бути довшою за 100 символів',
        ];
    }

    /**
     * Whether the user pressed "Створити і подати" rather than "Зберегти як чернетку".
     */
    public function wantsSubmission(): bool
    {
        return $this->input('action') === self::ACTION_SUBMIT;
    }

    /**
     * The validated item rows of the request.
     *
     * @return array<int, array{item_name: string, item_code?: string|null, quantity: int|string, unit: string, estimated_price?: float|string|null, category?: string|null}>
     */
    public function validatedItems(): array
    {
        return $this->validated('items');
    }
}
