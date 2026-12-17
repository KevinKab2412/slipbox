<?php

namespace App\Actions\Feeds;

use App\Models\User;

/**
 * Fetches every feed the user follows straight away, counting the ones that refreshed and the ones that failed.
 */
class RefreshAllFeeds
{
    public function __construct(private RefreshFeedNow $refreshFeed) {}

    /**
     * @return array{refreshed: int, failed: int}
     */
    public function handle(User $user): array
    {
        $refreshed = 0;
        $failed = 0;

        foreach ($user->feeds()->lazyById() as $feed) {
            if ($this->refreshFeed->handle($feed)->last_error === null) {
                $refreshed++;
            } else {
                $failed++;
            }
        }

        return ['refreshed' => $refreshed, 'failed' => $failed];
    }
}
