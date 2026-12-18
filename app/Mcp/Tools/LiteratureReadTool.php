<?php

namespace App\Mcp\Tools;

use App\Enums\NoteType;
use App\Http\Resources\LiteratureNoteResource;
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

#[Name('literature_read')]
#[Description('Read Literature notes: notes about one source, each holding saved passages from it with what Kevin made of them (point, context, response). action=list returns them, most recently edited first, with their source and passages. action=show returns one with its passages and the notes developed from it.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class LiteratureReadTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        if ($this->action($request, ['list', 'show']) === 'show') {
            $note = $this->note($user, 'view', $this->id($request), NoteType::Literature, 'Literature note');

            return Response::structured([
                'literature_note' => $this->plain(LiteratureNoteResource::make($note->load(['item:id,title,url', 'references', 'developedNotes:id,origin_note_id,title']))),
            ]);
        }

        ['limit' => $limit, 'offset' => $offset] = $this->page($request);

        $notes = $user->notes()
            ->where('type', NoteType::Literature)
            ->with(['item:id,title,url', 'references'])
            ->latest('updated_at')
            ->latest('id')
            ->offset($offset)
            ->limit($limit + 1)
            ->get();

        return Response::structured([
            'literature_notes' => $this->plain(LiteratureNoteResource::collection($notes->take($limit))),
            'offset' => $offset,
            'has_more' => $notes->count() > $limit,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'show'])->required(),
            'id' => $schema->integer()->description('The Literature note, for show.'),
            ...$this->pageSchema($schema),
        ];
    }
}
