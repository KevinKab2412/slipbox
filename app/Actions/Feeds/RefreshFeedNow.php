<?php

namespace App\Actions\Feeds;

use App\Jobs\RefreshFeed;
use App\Models\Feed;

/**
 * Fetches a feed straight away and imports its new entries, recording any error on the feed.
 */
class RefreshFeedNow
{
    public function handle(Feed $feed): Feed
    {
        RefreshFeed::dispatchSync($feed);

        return $feed->refresh();
    }
}
