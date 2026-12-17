<?php

namespace App\Actions\Feeds;

use App\Models\Feed;

/**
 * The outcome of following a feed: the feed, and whether it was new or already followed.
 */
final readonly class FeedSubscription
{
    public function __construct(
        public Feed $feed,
        public bool $alreadyFollowing,
        public int $libraryCount,
    ) {}
}
