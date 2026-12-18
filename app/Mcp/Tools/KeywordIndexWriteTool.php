<?php

namespace App\Mcp\Tools;

use App\Actions\Index\AddIndexEntry;
use App\Http\Requests\StoreIndexEntryRequest;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('keyword_index_write')]
#[Description('Add a keyword to the Index, pointing at a note where a line of thought begins. A keyword points at three notes at most, and a note is listed once per keyword.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class KeywordIndexWriteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $keyword = StoreIndexEntryRequest::normalizeKeyword($request->get('keyword'));
        $validated = Validator::validate(
            ['keyword' => $keyword, 'note_id' => $request->get('note_id')],
            StoreIndexEntryRequest::rulesFor($user, $keyword),
            (new StoreIndexEntryRequest)->messages(),
        );

        $entry = app(AddIndexEntry::class)->handle($user, $validated['keyword'], (int) $validated['note_id']);

        return Response::structured([
            'entry' => ['id' => $entry->id, 'keyword' => $entry->keyword, 'note_id' => $entry->note_id],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'keyword' => $schema->string()->max(60)->required()->description('The word Kevin would search for later.'),
            'note_id' => $schema->integer()->required()->description('The note it leads to.'),
        ];
    }
}
