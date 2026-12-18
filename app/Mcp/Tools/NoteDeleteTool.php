<?php

namespace App\Mcp\Tools;

use App\Actions\Notes\DeleteNote;
use App\Actions\Notes\RemoveNoteReference;
use App\Actions\Notes\UnlinkNotes;
use App\Enums\NoteType;
use App\Models\NoteLink;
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

#[Name('note_delete')]
#[Description('Remove things from the slip-box for good. action=delete deletes a note with its links, passages, index entries and margin threads. action=remove_reference removes a passage from a draft (filed notes keep theirs). action=unlink removes a link between two notes (link_id, from note_read show). Requires confirm=true; without it nothing changes and the reply says what would be removed.')]
#[IsDestructive]
#[IsOpenWorld(false)]
class NoteDeleteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        return match ($this->action($request, ['delete', 'remove_reference', 'unlink'])) {
            'delete' => $this->delete($request, $user),
            'remove_reference' => $this->removeReference($request, $user),
            default => $this->unlink($request, $user),
        };
    }

    private function delete(Request $request, User $user): Response|ResponseFactory
    {
        $note = $this->note($user, 'delete', $this->id($request), NoteType::Atomic, 'note');

        if (! $this->confirmed($request)) {
            $links = $note->outgoingLinks()->count() + $note->incomingLinks()->count();

            return $this->needsConfirmation('permanently delete note '.$note->id.' "'.($note->title ?? 'Untitled draft').'" with its '
                .$links.' '.Str::plural('link', $links).', '.$note->references()->count().' passages, '
                .$note->threads()->count().' margin threads and its index entries. This cannot be undone.');
        }

        app(DeleteNote::class)->handle($note);

        return Response::structured(['deleted' => true, 'id' => $note->id]);
    }

    private function removeReference(Request $request, User $user): Response|ResponseFactory
    {
        $note = $this->note($user, 'update', $this->id($request), NoteType::Atomic, 'note');
        $referenceId = $this->id($request, 'reference_id');
        $reference = NoteReference::query()->find($referenceId);

        if ($reference === null || $reference->note_id !== $note->id) {
            throw $this->notFound('passage', $referenceId);
        }

        if (! RemoveNoteReference::allows($note, $reference)) {
            return Response::error('Note '.$note->id.' is filed, and filed notes keep their passages.');
        }

        if (! $this->confirmed($request)) {
            return $this->needsConfirmation('remove the passage "'.Str::limit($reference->quote, 80).'" from draft '.$note->id.'.');
        }

        app(RemoveNoteReference::class)->handle($reference);

        return Response::structured(['removed' => true, 'note_id' => $note->id, 'reference_id' => $referenceId]);
    }

    private function unlink(Request $request, User $user): Response|ResponseFactory
    {
        $id = $this->id($request, 'link_id');
        $link = NoteLink::query()->with(['from', 'to'])->find($id);

        if ($link === null) {
            throw $this->notFound('link', $id);
        }

        $this->authorize($user, 'update', $link->from, 'link', $id);

        if (! $this->confirmed($request)) {
            return $this->needsConfirmation('remove the '.$link->relation->value.' link from note '.$link->from_note_id.' "'.($link->from->title ?? 'Untitled draft')
                .'" to note '.$link->to_note_id.' "'.($link->to->title ?? 'Untitled draft').'".');
        }

        app(UnlinkNotes::class)->handle($link);

        return Response::structured(['unlinked' => true, 'link_id' => $id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['delete', 'remove_reference', 'unlink'])->required(),
            'id' => $schema->integer()->description('The note, for delete and remove_reference.'),
            'reference_id' => $schema->integer()->description('For remove_reference: the passage, from note_read show.'),
            'link_id' => $schema->integer()->description('For unlink: the link, from note_read show.'),
            'confirm' => $this->confirmSchema($schema),
        ];
    }
}
