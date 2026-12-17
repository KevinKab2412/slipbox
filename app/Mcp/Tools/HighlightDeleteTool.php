<?php

namespace App\Mcp\Tools;

use App\Actions\Highlights\DeleteHighlight;
use App\Models\Highlight;
use App\Models\NoteReference;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('highlight_delete')]
#[Description('Delete a highlight for good. Notes that quote it keep their copy of the passage. Requires confirm=true; without it nothing changes and the reply says what would be deleted.')]
#[IsDestructive]
#[IsOpenWorld(false)]
class HighlightDeleteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $id = $this->id($request);
        $highlight = Highlight::query()->with('item')->find($id);

        if ($highlight === null || $highlight->item === null) {
            throw $this->notFound('highlight', $id);
        }

        $this->authorize($user, 'delete', $highlight, 'highlight', $id);

        if (! $this->confirmed($request)) {
            $quoted = NoteReference::query()->where('highlight_id', $highlight->id)->count();

            return $this->needsConfirmation('permanently delete highlight '.$highlight->id.' ("'.Str::limit($highlight->quote, 80).'") on "'.($highlight->item->title ?? $highlight->item->url).'". '
                .$quoted.' '.Str::plural('note passage', $quoted).' quoting it would keep their copy.');
        }

        app(DeleteHighlight::class)->handle($highlight);

        return Response::structured(['deleted' => true, 'id' => $id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The highlight to delete.'),
            'confirm' => $this->confirmSchema($schema),
        ];
    }
}
