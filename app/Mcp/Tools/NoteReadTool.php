<?php

namespace App\Mcp\Tools;

use App\Actions\Notes\DescribeNote;
use App\Actions\Notes\SearchNotes;
use App\Ai\Agents\MarginAgent;
use App\Enums\NoteType;
use App\Http\Resources\NoteNeighbourhoodResource;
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

#[Name('note_read')]
#[Description('Read the slip-box\'s notes (each states one idea in Kevin\'s own words, starts as a draft and is filed once it has a title, an idea and a place next to another note). action=list returns notes, drafts first then newest. action=show returns one note with what it still needs for filing, its neighbourhood (the note it goes under, before and after it, beside it, its connections and backlinks, with link ids), the passages it draws on, its open margin threads and, for an unfinished draft, filed notes it might sit near. action=search finds notes, Literature notes, projects, sources and Inbox captures by their words (q; only=notes or only=material narrows it; except leaves one note out).')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class NoteReadTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        return match ($this->action($request, ['list', 'show', 'search'])) {
            'list' => $this->list($request, $user),
            'show' => $this->show($request, $user),
            default => Response::structured(['results' => app(SearchNotes::class)->handle($user, $request->validate(SearchNotes::rules()))]),
        };
    }

    private function list(Request $request, User $user): ResponseFactory
    {
        ['limit' => $limit, 'offset' => $offset] = $this->page($request);

        $notes = $user->notes()
            ->where('type', NoteType::Atomic)
            ->orderByRaw('filed_at is not null')
            ->latest('updated_at')
            ->latest('id')
            ->offset($offset)
            ->limit($limit + 1)
            ->get();

        return Response::structured([
            'notes' => array_map(
                fn (array $note): array => Arr::only($note, ['id', 'title', 'idea', 'filed_at', 'updated_at']),
                $this->plain(NoteResource::collection($notes->take($limit))),
            ),
            'offset' => $offset,
            'has_more' => $notes->count() > $limit,
        ]);
    }

    private function show(Request $request, User $user): ResponseFactory
    {
        $note = $this->note($user, 'view', $this->id($request), NoteType::Atomic, 'note');
        $describe = app(DescribeNote::class);
        $note->load(['item', 'origin.item']);
        $missing = $note->missingForFiling();

        return Response::structured([
            'note' => $this->plain(new NoteResource($note)),
            'missing_for_filing' => $missing,
            'neighbourhood' => $this->plain(new NoteNeighbourhoodResource($note)),
            'origin' => $note->origin ? [
                'id' => $note->origin->id,
                'title' => $note->origin->title,
                'item_id' => $note->origin->item?->id,
            ] : null,
            'references' => $describe->references($note),
            'open_threads' => $this->plain($describe->openThreads($note)),
            'margin_ready' => MarginAgent::isConfigured(),
            'nearby' => $note->filed_at === null && $missing !== [] ? $note->nearby()->map(NoteNeighbourhoodResource::brief(...))->all() : [],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'show', 'search'])->required(),
            'id' => $schema->integer()->description('The note, for show.'),
            'q' => $schema->string()->max(200)->description('For search: the words to look for.'),
            'only' => $schema->string()->enum(['notes', 'material'])->description('For search: notes for notes only, material for notes, Literature notes, projects and sources.'),
            'except' => $schema->integer()->description('For search: a note to leave out.'),
            ...$this->pageSchema($schema),
        ];
    }
}
