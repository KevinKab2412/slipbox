<?php

namespace App\Mcp\Tools;

use App\Enums\ItemLocation;
use App\Http\Resources\FeedResource;
use App\Http\Resources\ItemSummaryResource;
use App\Models\Feed;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('feed_read')]
#[Description('Read followed feeds. action=list returns every feed with how many of its posts are in the library, when it was last fetched and its last error. action=show returns one feed and its posts in the library, newest first. Reading never fetches feeds: use feed_write action=refresh for that.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class FeedReadTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        if ($this->action($request, ['list', 'show']) === 'list') {
            return Response::structured([
                'feeds' => $this->plain(FeedResource::collection($user->feeds()->withCount('libraryItems')->orderBy('title')->get())),
            ]);
        }

        $feed = $this->find($user, 'view', Feed::class, $this->id($request), 'feed');
        ['limit' => $limit, 'offset' => $offset] = $this->page($request);

        $items = $feed->items()
            ->where('location', ItemLocation::Library)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit + 1)
            ->get();

        return Response::structured([
            'feed' => $this->plain(FeedResource::make($feed->loadCount('libraryItems'))),
            'items' => $this->plain(ItemSummaryResource::collection($items->take($limit))),
            'offset' => $offset,
            'has_more' => $items->count() > $limit,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'show'])->required(),
            'id' => $schema->integer()->description('The feed, for show.'),
            ...$this->pageSchema($schema),
        ];
    }
}
