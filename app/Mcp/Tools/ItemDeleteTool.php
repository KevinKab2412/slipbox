<?php

namespace App\Mcp\Tools;

use App\Actions\Items\DeleteItem;
use App\Models\Item;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('item_delete')]
#[Description('Delete a library item (it moves to the trash and leaves the library; saving the same link again brings it back with its highlights). Requires confirm=true; without it nothing changes and the reply says what would be deleted.')]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ItemDeleteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $item = $this->find($user, 'delete', Item::class, $this->id($request), 'item');

        if (! $this->confirmed($request)) {
            $highlights = $item->highlights()->count();

            return $this->needsConfirmation('delete item '.$item->id.' "'.($item->title ?? $item->url).'", with its '.$highlights.' '.Str::plural('highlight', $highlights).'. It goes to the trash; saving the link again restores it.');
        }

        app(DeleteItem::class)->handle($item);

        return Response::structured(['deleted' => true, 'id' => $item->id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The item to delete.'),
            'confirm' => $this->confirmSchema($schema),
        ];
    }
}
