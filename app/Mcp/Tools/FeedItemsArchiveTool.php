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
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('feed_items_archive')]
#[Description('Archive a feed\'s posts in the library in bulk: all of them, or the ids given. Archived posts stay in the archive and can be moved back one at a time with item_write action=update. Requires confirm=true; without it nothing changes and the reply says how many posts would be archived.')]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class FeedItemsArchiveTool extends SlipboxTool
{
    use HandlesFeedItems;

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        return $this->applyToFeedItems($request, $user, FeedItemAction::Archive, app(ApplyFeedItemAction::class));
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->feedItemsSchema($schema);
    }
}
