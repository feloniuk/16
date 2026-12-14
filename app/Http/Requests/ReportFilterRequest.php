<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class ReportFilterRequest extends FormRequest
{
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
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date_from.date' => 'Некоректна дата початку періоду',
            'date_to.date' => 'Некоректна дата кінця періоду',
            'date_to.after_or_equal' => 'Дата кінця періоду не може бути раніше за дату початку',
            'branch_id.integer' => 'Некоректна філія',
            'branch_id.exists' => 'Філію не знайдено',
        ];
    }

    /**
     * First day of the report period; the last month is shown when no date is given.
     */
    public function dateFrom(): CarbonImmutable
    {
        $dateFrom = $this->validated('date_from');

        return ($dateFrom ? CarbonImmutable::parse($dateFrom) : CarbonImmutable::now()->subMonth())->startOfDay();
    }

    /**
     * Last day of the report period.
     */
    public function dateTo(): CarbonImmutable
    {
        $dateTo = $this->validated('date_to');

        return ($dateTo ? CarbonImmutable::parse($dateTo) : CarbonImmutable::now())->endOfDay();
    }

    public function branchId(): ?int
    {
        $branchId = $this->validated('branch_id');

        return $branchId ? (int) $branchId : null;
    }

    protected function getRedirectUrl(): string
    {
        return $this->redirector->getUrlGenerator()->previous(route('reports.index'));
    }
}
