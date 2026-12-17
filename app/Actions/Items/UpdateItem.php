<?php

namespace App\Actions\Items;

use App\Enums\ItemLocation;
use App\Models\Item;
use Illuminate\Support\Facades\DB;

/**
 * Moves an item between the library and the archive, and edits my note and source overview on it.
 * Only the fields given are changed; the overview's sections are merged into the saved ones.
 */
class UpdateItem
{
    /**
     * @param  array{location?: string, note?: string|null, source_overview?: array<string, string|null>}  $changes  validated by UpdateItemRequest
     */
    public function handle(Item $item, array $changes): void
    {
        if (array_key_exists('location', $changes)) {
            $item->moveTo(ItemLocation::from($changes['location']));
        }

        if (array_key_exists('note', $changes)) {
            $item->update(['note' => $changes['note']]);
        }

        if (array_key_exists('source_overview', $changes)) {
            DB::transaction(function () use ($item, $changes): void {
                $locked = Item::query()->lockForUpdate()->findOrFail($item->id);
                $locked->update(['source_overview' => array_replace($locked->source_overview ?? [], $changes['source_overview'])]);
            });
        }
    }
}
