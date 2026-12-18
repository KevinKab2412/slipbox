<?php

namespace App\Mcp\Tools;

use App\Actions\Index\BuildKeywordIndex;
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

#[Name('keyword_index_read')]
#[Description('Read the Index: keywords, each leading to up to three notes where a line of thought begins (with entry ids and how many notes sit beneath each), and the loose ends still to tie in: unplaced drafts, filed notes with a single neighbour, and sources with highlights not yet developed.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class KeywordIndexReadTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $index = app(BuildKeywordIndex::class);

        return Response::structured([
            'keywords' => $this->plain($index->keywords($user)),
            'loose_ends' => $index->looseEnds($user),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
