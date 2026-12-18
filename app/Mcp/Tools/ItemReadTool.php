<?php

namespace App\Mcp\Tools;

use App\Actions\Library\ListLibraryItems;
use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Http\Resources\HighlightResource;
use App\Http\Resources\ItemResource;
use App\Http\Resources\ItemSummaryResource;
use App\Http\Resources\LiteratureNoteResource;
use App\Models\Item;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('item_read')]
#[Description('Read the library: saved links and followed feeds\' posts. action=list returns items in the library (default) or the archive, newest arrivals first, with counts per location; filter by kind (article or video). action=show returns one item with its highlights and Literature notes; include_content=true adds the article HTML and video transcript. Reading never fetches content or refreshes feeds: use item_write action=refetch for that.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ItemReadTool extends SlipboxTool
{
    public function __construct(private ListLibraryItems $library) {}

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        return match ($this->action($request, ['list', 'show'])) {
            'list' => $this->list($request, $user),
            default => $this->show($request, $user),
        };
    }

    private function list(Request $request, User $user): ResponseFactory
    {
        $validated = $request->validate([
            'location' => ['nullable', Rule::enum(ItemLocation::class)],
            'kind' => ['nullable', Rule::enum(ItemKind::class)],
        ]);
        ['limit' => $limit, 'offset' => $offset] = $this->page($request);
        $location = ItemLocation::from($validated['location'] ?? ItemLocation::Library->value);
        $kind = isset($validated['kind']) ? ItemKind::from($validated['kind']) : null;

        $items = $this->library->query($user, $location, $kind)->offset($offset)->limit($limit + 1)->get();

        return Response::structured([
            'location' => $location->value,
            'kind' => $kind?->value,
            'counts' => $this->plain($this->library->counts($user, $kind)),
            'items' => $this->plain(ItemSummaryResource::collection($items->take($limit))),
            'offset' => $offset,
            'has_more' => $items->count() > $limit,
        ]);
    }

    private function show(Request $request, User $user): ResponseFactory
    {
        $item = $this->find($user, 'view', Item::class, $this->id($request), 'item');
        $includeContent = $request->validate(['include_content' => ['nullable', 'boolean']])['include_content'] ?? false;

        $item->load('feed');
        $details = $this->plain(ItemResource::make($item));

        return Response::structured([
            'item' => $includeContent ? $details : Arr::except($details, ['content_html', 'transcript']),
            'highlights' => $this->plain(HighlightResource::collection($item->highlights()->with('developedInto')->get())),
            'literature_notes' => $this->plain(LiteratureNoteResource::collection($item->literatureNotes()
                ->with(['references', 'developedNotes:id,origin_note_id,title'])
                ->latest('updated_at')
                ->latest('id')
                ->get())),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'show'])->required(),
            'id' => $schema->integer()->description('The item, for show.'),
            'location' => $schema->string()->enum(array_column(ItemLocation::cases(), 'value'))->description('For list: library (default) or archive.'),
            'kind' => $schema->string()->enum(array_column(ItemKind::cases(), 'value'))->description('For list: only articles or only videos.'),
            'include_content' => $schema->boolean()->description('For show: include the article HTML and the video transcript, which can be long.'),
            ...$this->pageSchema($schema),
        ];
    }
}
