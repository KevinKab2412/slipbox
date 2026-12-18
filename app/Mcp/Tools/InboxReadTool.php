<?php

namespace App\Mcp\Tools;

use App\Actions\Inbox\ListInbox;
use App\Enums\NoteType;
use App\Http\Resources\NoteResource;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('inbox_read')]
#[Description('Read the Inbox: fleeting notes (quick captures) waiting to be developed into notes, turned into project actions or let go, oldest first. Returns those to review now, those set aside for later, and Kevin\'s projects (for inbox_write action=to_task).')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class InboxReadTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        ['now' => $now, 'later' => $later] = app(ListInbox::class)->handle($user);
        $brief = fn (array $note): array => Arr::only($note, ['id', 'body', 'item', 'created_at']);

        return Response::structured([
            'now' => array_map($brief, $this->plain(NoteResource::collection($now))),
            'later' => array_map($brief, $this->plain(NoteResource::collection($later))),
            'projects' => $this->plain($user->notes()
                ->where('type', NoteType::Project)
                ->orderBy('title')
                ->get(['id', 'title'])),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
