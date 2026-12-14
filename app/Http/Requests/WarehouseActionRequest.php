<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for warehouse form actions submitted from several pages: a validation failure
 * returns to the page the form was sent from, or to the warehouse list when there is no referer.
 */
abstract class WarehouseActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'warehouse_keeper'], true);
    }

    protected function getRedirectUrl(): string
    {
        return $this->redirector->getUrlGenerator()->previous(route('warehouse.index'));
    }
}
