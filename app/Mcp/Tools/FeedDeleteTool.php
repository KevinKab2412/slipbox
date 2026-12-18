<?php

namespace App\Mcp\Tools;

use App\Actions\Feeds\DeleteFeed;
use App\Models\Feed;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('feed_delete')]
#[Description('Unsubscribe from a feed and permanently delete every post it brought in (library, archive and trash) with their highlights. This cannot be undone. Requires confirm=true; without it nothing changes and the reply gives the counts that would be deleted.')]
#[IsDestructive]
#[IsOpenWorld(false)]
class FeedDeleteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $feed = $this->find($user, 'delete', Feed::class, $this->id($request), 'feed');
        $deleteFeed = app(DeleteFeed::class);
        $counts = $deleteFeed->preview($feed);

        if (! $this->confirmed($request)) {
            return $this->needsConfirmation('unsubscribe from "'.$feed->title.'" and permanently delete its '.$counts['items'].' posts ('
                .$counts['in_library'].' in the library, '.$counts['archived'].' archived, '.$counts['already_deleted'].' already in the trash) and '
                .$counts['highlights'].' highlights on them. This cannot be undone.');
        }

        $deleted = $deleteFeed->handle($feed);

        return Response::structured([
            'deleted' => true,
            'feed_id' => $feed->id,
            'title' => $feed->title,
            'posts_deleted' => $deleted,
            'highlights_deleted' => $counts['highlights'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The feed to unsubscribe from.'),
            'confirm' => $this->confirmSchema($schema),
        ];
    }
}
