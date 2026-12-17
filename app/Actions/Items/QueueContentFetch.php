<?php

namespace App\Actions\Items;

use App\Enums\FetchStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;

/**
 * Queues fetching an item's full content (article text, or a video's transcript) when it still needs it.
 */
class QueueContentFetch
{
    /**
     * @return bool whether a fetch was queued
     */
    public function handle(Item $item): bool
    {
        if (! $item->needsFetch()) {
            return false;
        }

        $item->update(['fetch_status' => FetchStatus::Pending]);
        FetchItemContent::dispatch($item);

        return true;
    }
}
