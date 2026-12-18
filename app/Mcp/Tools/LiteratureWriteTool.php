<?php

namespace App\Mcp\Tools;

use App\Actions\Literature\UpdateLiteratureNote;
use App\Enums\NoteType;
use App\Http\Resources\LiteratureNoteResource;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('literature_write')]
#[Description('Edit a Literature note: replace its title and/or summary (body), and/or what Kevin made of one of its passages (reference: id plus point, context, response). New Literature notes start from a highlight: highlight_write action=save_to_literature. To develop one into a note, use note_write action=develop_literature.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class LiteratureWriteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $note = $this->note($user, 'update', $this->id($request), NoteType::Literature, 'Literature note');
        $validated = $request->validate(UpdateLiteratureNote::rules());

        if ($validated === []) {
            return Response::error('Give a title, a body or a reference to change.');
        }

        app(UpdateLiteratureNote::class)->handle($note, $validated);

        return Response::structured([
            'literature_note' => $this->plain(LiteratureNoteResource::make($note->refresh()->load(['item:id,title,url', 'references']))),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The Literature note.'),
            'title' => $schema->string()->max(200)->description('A new title.'),
            'body' => $schema->string()->max(20000)->nullable()->description('A new summary; null clears it.'),
            'reference' => $schema->object([
                'id' => $schema->integer()->required(),
                'point' => $schema->string()->max(20000)->nullable(),
                'context' => $schema->string()->max(20000)->nullable(),
                'response' => $schema->string()->max(20000)->nullable(),
            ])->description('One passage to update, by its id from literature_read.'),
        ];
    }
}
