<?php

namespace App\Actions;

use App\Actions\Feeds\FeedSubscription;
use App\Models\User;
use App\Services\Feeds\FeedDiscovery;
use App\Services\Feeds\FeedImporter;
use App\Services\Feeds\FeedNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Finds the feed behind what the user entered, follows it, and imports its latest entries into the library.
 */
class SubscribeToFeed
{
    public function __construct(private FeedDiscovery $discovery, private FeedImporter $importer) {}

    /**
     * @throws ValidationException when no feed can be found
     */
    public function handle(User $user, string $input): FeedSubscription
    {
        try {
            ['url' => $url, 'feed' => $parsed] = $this->discovery->discover($input);
        } catch (FeedNotFoundException $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }

        $feed = $user->feeds()->firstWhere('url', $url);

        if ($feed !== null) {
            return new FeedSubscription($feed, alreadyFollowing: true, libraryCount: $feed->libraryItems()->count());
        }

        $feed = $user->feeds()->create([
            'title' => Str::limit($parsed->title, 250),
            'url' => $url,
            'site_url' => $parsed->siteUrl,
            'is_youtube' => str_starts_with($url, 'https://www.youtube.com/feeds/'),
        ]);

        $this->importer->import($feed, $parsed);

        return new FeedSubscription($feed, alreadyFollowing: false, libraryCount: $feed->libraryItems()->count());
    }
}
