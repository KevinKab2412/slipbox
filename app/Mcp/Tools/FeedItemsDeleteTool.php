<?php

namespace App\Mcp\Tools;

use App\Actions\Feeds\ApplyFeedItemAction;
use App\Enums\FeedItemAction;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('feed_items_delete')]
#[Description('Delete a feed\'s posts in the library in bulk: all of them, or the ids given. They move to the trash with their highlights; there is no undo in bulk. Requires confirm=true; without it nothing changes and the reply says how many posts would be deleted.')]
#[IsDestructive]
#[IsOpenWorld(false)]
class FeedItemsDeleteTool extends SlipboxTool
{
    use HandlesFeedItems;

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        return $this->applyToFeedItems($request, $user, FeedItemAction::Delete, app(ApplyFeedItemAction::class));
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->feedItemsSchema($schema);
    }
}
