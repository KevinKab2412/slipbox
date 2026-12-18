<?php

namespace App\Actions\Items;

use App\Actions\ClipUrl;
use App\Actions\Feeds\FeedSubscription;
use App\Actions\SubscribeToFeed;
use App\Models\Item;
use App\Models\User;
use App\Services\YouTube\YouTube;
use Illuminate\Validation\ValidationException;

/**
 * Saves a link to the library. A YouTube channel link subscribes to the channel's feed instead.
 */
class SaveLink
{
    public function __construct(private ClipUrl $clipUrl, private SubscribeToFeed $subscribe) {}

    /**
     * @throws ValidationException when a channel link has no feed
     */
    public function handle(User $user, string $url, ?string $title = null): Item|FeedSubscription
    {
        if (YouTube::isChannelUrl($url)) {
            return $this->subscribe->handle($user, $url);
        }

        return $this->clipUrl->handle($user, $url, $title);
    }
}
