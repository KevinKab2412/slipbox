<?php

namespace App\Mcp\Tools;

use App\Actions\Literature\RemoveLiteratureReference;
use App\Actions\Notes\DeleteNote;
use App\Enums\NoteType;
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

#[Name('literature_delete')]
#[Description('Remove from Literature notes for good. action=delete deletes a Literature note and its saved passages (the highlights stay, and notes developed from it keep their copies). action=remove_reference removes one passage (a Literature note keeps at least one). Requires confirm=true; without it nothing changes and the reply says what would be removed.')]
#[IsDestructive]
#[IsOpenWorld(false)]
class LiteratureDeleteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $action = $this->action($request, ['delete', 'remove_reference']);

        if ($action === 'delete') {
            $note = $this->note($user, 'delete', $this->id($request), NoteType::Literature, 'Literature note');

            if (! $this->confirmed($request)) {
                $passages = $note->references()->count();

                return $this->needsConfirmation('permanently delete Literature note '.$note->id.' "'.$note->title.'" and its '.$passages.' '.Str::plural('passage', $passages).'. This cannot be undone.');
            }

            app(DeleteNote::class)->handle($note);

            return Response::structured(['deleted' => true, 'id' => $note->id]);
        }

        $note = $this->note($user, 'update', $this->id($request), NoteType::Literature, 'Literature note');
        $referenceId = $this->id($request, 'reference_id');
        $reference = NoteReference::query()->find($referenceId);

        if ($reference === null || $reference->note_id !== $note->id) {
            throw $this->notFound('passage', $referenceId);
        }

        if (! $this->confirmed($request)) {
            return $this->needsConfirmation('remove the passage "'.Str::limit($reference->quote, 80).'" from Literature note '.$note->id.'.');
        }

        app(RemoveLiteratureReference::class)->handle($note, $reference);

        return Response::structured(['removed' => true, 'id' => $note->id, 'reference_id' => $referenceId]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['delete', 'remove_reference'])->required(),
            'id' => $schema->integer()->required()->description('The Literature note.'),
            'reference_id' => $schema->integer()->description('For remove_reference: the passage, from literature_read.'),
            'confirm' => $this->confirmSchema($schema),
        ];
    }
}
