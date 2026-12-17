<?php

namespace App\Actions\Feeds;

use App\Enums\FeedItemAction;
use App\Enums\ItemLocation;
use App\Models\Feed;
use App\Models\Item;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Archives or deletes a feed's items in the library: all of them, or a selection.
 */
class ApplyFeedItemAction
{
    /**
     * How many of the feed's library items the action would touch.
     *
     * @param  list<int>|null  $ids  null for all of the feed's library items
     */
    public function count(Feed $feed, ?array $ids): int
    {
        return $this->items($feed, $ids)->count();
    }

    /**
     * @param  list<int>|null  $ids  null for all of the feed's library items
     * @return int how many items were archived or deleted
     */
    public function handle(Feed $feed, FeedItemAction $action, ?array $ids): int
    {
        $items = $this->items($feed, $ids);

        return $action === FeedItemAction::Delete
            ? (int) $items->delete()
            : $items->update(['location' => ItemLocation::Archive, 'location_changed_at' => now()]);
    }

    /**
     * @param  list<int>|null  $ids
     * @return HasMany<Item, Feed>
     */
    private function items(Feed $feed, ?array $ids): HasMany
    {
        return $feed->libraryItems()->when($ids !== null, fn ($query) => $query->whereKey($ids));
    }
}
