<?php

namespace App\Actions\Feeds;

use App\Jobs\RefreshFeed;
use App\Models\User;

/**
 * Queues a background refresh of every feed not fetched in the last while, as the library does when opened.
 */
class QueueStaleFeedRefreshes
{
    /** Feeds older than this are refreshed in the background. */
    public const int StaleAfterMinutes = 30;

    public function handle(User $user): void
    {
        $user->feeds()
            ->where(fn ($query) => $query->whereNull('last_fetched_at')
                ->orWhere('last_fetched_at', '<', now()->subMinutes(self::StaleAfterMinutes)))
            ->each(fn ($feed) => RefreshFeed::dispatch($feed));
    }
}
