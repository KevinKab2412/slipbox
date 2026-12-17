<?php

namespace App\Mcp\Tools;

use App\Actions\Feeds\RefreshAllFeeds;
use App\Actions\Feeds\RefreshFeedNow;
use App\Actions\SubscribeToFeed;
use App\Http\Requests\StoreFeedRequest;
use App\Http\Resources\FeedResource;
use App\Models\Feed;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('feed_write')]
#[Description('Follow and refresh feeds; each action fetches from the web straight away. action=subscribe finds the feed behind a site, feed or YouTube channel address, follows it and imports its latest posts into the library (following one already followed changes nothing). action=refresh fetches one feed now and imports new posts. action=refresh_all fetches every followed feed now and reports how many refreshed and failed.')]
#[IsDestructive(false)]
#[IsOpenWorld]
class FeedWriteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        return match ($this->action($request, ['subscribe', 'refresh', 'refresh_all'])) {
            'subscribe' => $this->subscribe($request, $user),
            'refresh' => $this->refresh($request, $user),
            default => Response::structured(app(RefreshAllFeeds::class)->handle($user)),
        };
    }

    private function subscribe(Request $request, User $user): ResponseFactory
    {
        $store = new StoreFeedRequest;
        $url = $request->get('url');
        $validated = Validator::validate(['url' => StoreFeedRequest::normalizeUrl(is_string($url) ? $url : '')], $store->rules(), $store->messages());

        $subscription = app(SubscribeToFeed::class)->handle($user, $validated['url']);

        return Response::structured([
            'already_following' => $subscription->alreadyFollowing,
            'feed' => $this->plain(FeedResource::make($subscription->feed)),
            'library_count' => $subscription->libraryCount,
        ]);
    }

    private function refresh(Request $request, User $user): ResponseFactory
    {
        $feed = $this->find($user, 'update', Feed::class, $this->id($request), 'feed');

        $feed = app(RefreshFeedNow::class)->handle($feed);

        return Response::structured([
            'refreshed' => $feed->last_error === null,
            'feed' => $this->plain(FeedResource::make($feed->loadCount('libraryItems'))),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['subscribe', 'refresh', 'refresh_all'])->required(),
            'id' => $schema->integer()->description('The feed, for refresh.'),
            'url' => $schema->string()->max(2048)->description('For subscribe: a site, feed or YouTube channel address (an @handle works too).'),
        ];
    }
}
