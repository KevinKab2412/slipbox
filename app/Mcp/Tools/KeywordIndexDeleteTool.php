<?php

namespace App\Mcp\Tools;

use App\Actions\Index\RemoveIndexEntry;
use App\Models\IndexEntry;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('keyword_index_delete')]
#[Description('Remove a keyword\'s pointer to a note from the Index (entry id from keyword_index_read). The note stays. Requires confirm=true; without it nothing changes and the reply says what would be removed.')]
#[IsDestructive]
#[IsOpenWorld(false)]
class KeywordIndexDeleteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $entry = $this->find($user, 'delete', IndexEntry::class, $this->id($request), 'index entry');

        if (! $this->confirmed($request)) {
            return $this->needsConfirmation('remove the keyword "'.$entry->keyword.'" pointing at note '.$entry->note_id.' from the Index.');
        }

        app(RemoveIndexEntry::class)->handle($entry);

        return Response::structured(['removed' => true, 'id' => $entry->id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The index entry.'),
            'confirm' => $this->confirmSchema($schema),
        ];
    }
}
