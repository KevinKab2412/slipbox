<?php

namespace App\Mcp\Tools;

use App\Actions\Feeds\ApplyFeedItemAction;
use App\Enums\FeedItemAction;
use App\Http\Requests\FeedItemsActionRequest;
use App\Models\Feed;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

/**
 * @mixin SlipboxTool
 */
trait HandlesFeedItems
{
    private function applyToFeedItems(Request $request, User $user, FeedItemAction $action, ApplyFeedItemAction $apply): Response|ResponseFactory
    {
        $feed = $this->find($user, 'update', Feed::class, $this->id($request, 'feed_id'), 'feed');
        $ids = $request->get('ids');
        $validated = Validator::validate([
            'action' => $action->value,
            ...($ids === null ? ['scope' => 'all'] : ['scope' => 'selected', 'ids' => $ids]),
        ], (new FeedItemsActionRequest)->rules());
        $selected = $validated['scope'] === 'selected' ? array_values(array_map(intval(...), $validated['ids'])) : null;

        $count = $apply->count($feed, $selected);
        $verb = $action === FeedItemAction::Delete ? 'delete' : 'archive';

        if (! $this->confirmed($request)) {
            return $this->needsConfirmation($verb.' '.$count.' of '.$feed->title.'\'s '.Str::plural('post', $count).' in the library'
                .($selected === null ? ' (all of them).' : ' (of the '.count($selected).' ids given).'));
        }

        return Response::structured([
            'feed_id' => $feed->id,
            'action' => $action->value,
            'count' => $apply->handle($feed, $action, $selected),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    private function feedItemsSchema(JsonSchema $schema): array
    {
        return [
            'feed_id' => $schema->integer()->required()->description('The feed whose library posts to change.'),
            'ids' => $schema->array()->items($schema->integer())->description('Only these posts. Leave out for all of the feed\'s posts in the library.'),
            'confirm' => $this->confirmSchema($schema),
        ];
    }
}
