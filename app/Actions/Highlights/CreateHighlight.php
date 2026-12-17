<?php

namespace App\Actions\Highlights;

use App\Models\Highlight;
use App\Models\Item;

/**
 * Highlights a passage of an item, anchored by its quote and the text either side of it.
 */
class CreateHighlight
{
    public function handle(Item $item, string $quote, ?string $prefix, ?string $suffix, int $position, ?string $note): Highlight
    {
        return $item->highlights()->create([
            'quote' => $quote,
            'prefix' => $prefix ?? '',
            'suffix' => $suffix ?? '',
            'position' => $position,
            'note' => $note,
        ]);
    }
}
