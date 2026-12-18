<?php

namespace App\Actions\Feeds;

use App\Enums\ItemLocation;
use App\Models\Feed;
use App\Models\Highlight;
use Illuminate\Support\Facades\DB;

/**
 * Unsubscribes and deletes every post the feed brought in, archived and deleted ones included, with their
 * highlights. They are removed for good so that subscribing again brings them back instead of skipping them
 * as deleted.
 */
class DeleteFeed
{
    /**
     * What deleting the feed would remove.
     *
     * @return array{items: int, in_library: int, archived: int, already_deleted: int, highlights: int}
     */
    public function preview(Feed $feed): array
    {
        $items = $feed->items()->withTrashed();

        return [
            'items' => (clone $items)->count(),
            'in_library' => $feed->libraryItems()->count(),
            'archived' => $feed->items()->where('location', '!=', ItemLocation::Library)->count(),
            'already_deleted' => (clone $items)->onlyTrashed()->count(),
            'highlights' => Highlight::query()->whereIn('item_id', (clone $items)->select('id'))->count(),
        ];
    }

    /**
     * @return int how many posts were deleted
     */
    public function handle(Feed $feed): int
    {
        return DB::transaction(function () use ($feed): int {
            $count = $feed->items()->withTrashed()->forceDelete();
            $feed->delete();

            return (int) $count;
        });
    }
}
