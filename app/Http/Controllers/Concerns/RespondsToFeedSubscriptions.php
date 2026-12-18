<?php

namespace App\Http\Controllers\Concerns;

use App\Actions\Feeds\FeedSubscription;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

trait RespondsToFeedSubscriptions
{
    /**
     * Open the followed feed, saying whether it was new.
     */
    protected function subscribed(FeedSubscription $subscription): RedirectResponse
    {
        $feed = $subscription->feed;

        Inertia::flash('toast', $subscription->alreadyFollowing
            ? ['type' => 'info', 'message' => 'You already follow '.$feed->title.'.']
            : ['type' => 'success', 'message' => 'Subscribed to '.$feed->title.' ('.$subscription->libraryCount.' items).']);

        return to_route('feeds.show', $feed);
    }
}
