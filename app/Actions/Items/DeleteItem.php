<?php

namespace App\Actions\Items;

use App\Models\Item;

/**
 * Moves an item to the trash. Saving the same link again brings it back. Deleting one that is already
 * deleted (from a stale page or a repeated click) is harmless.
 */
class DeleteItem
{
    /**
     * @return bool whether the item was deleted now, rather than already
     */
    public function handle(Item $item): bool
    {
        if ($item->trashed()) {
            return false;
        }

        $item->delete();

        return true;
    }
}
