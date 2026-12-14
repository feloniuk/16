<?php

namespace App\Http\Requests;

use App\Http\Controllers\WarehouseController;
use App\Models\RoomInventory;

/**
 * Base for actions on a single warehouse item (route parameter `item`): a record that does not belong
 * to the warehouse branch is a 404 before any validation, and a validation failure without a referer
 * returns to a page of that item instead of the site root.
 */
abstract class WarehouseItemActionRequest extends WarehouseActionRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        abort_if(
            $item instanceof RoomInventory && (int) $item->branch_id !== WarehouseController::WAREHOUSE_BRANCH_ID,
            404,
            'Це не складський товар'
        );

        return parent::authorize();
    }

    /**
     * Name of the item route used when the browser sent no referer.
     */
    protected function fallbackRouteName(): string
    {
        return 'warehouse.show';
    }

    protected function getRedirectUrl(): string
    {
        return $this->redirector->getUrlGenerator()->previous(
            route($this->fallbackRouteName(), $this->route('item'))
        );
    }
}
