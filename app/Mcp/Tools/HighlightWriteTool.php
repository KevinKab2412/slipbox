<?php

namespace App\Mcp\Tools;

use App\Actions\Highlights\CreateHighlight;
use App\Actions\Highlights\UpdateHighlightNote;
use App\Actions\Literature\SaveHighlightToLiteratureNote;
use App\Http\Requests\StoreHighlightRequest;
use App\Http\Requests\UpdateHighlightRequest;
use App\Http\Resources\HighlightResource;
use App\Http\Resources\LiteratureNoteResource;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('highlight_write')]
#[Description('Highlight passages of library items and work with them. action=create highlights a passage of an item: quote is the exact text, position its character offset in the item\'s text, prefix and suffix up to 255 characters of text just before and after it (they anchor the highlight). action=update_note replaces the note on a highlight (null clears it). action=save_to_literature saves a highlight to a Literature note about its item: a new note (give title, optional body) or an existing one (give note_id), with optional point, context and response for the passage.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class HighlightWriteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        return match ($this->action($request, ['create', 'update_note', 'save_to_literature'])) {
            'create' => $this->create($request, $user),
            'update_note' => $this->updateNote($request, $user),
            default => $this->saveToLiterature($request, $user),
        };
    }

    private function create(Request $request, User $user): ResponseFactory
    {
        $item = $this->find($user, 'update', Item::class, $this->id($request, 'item_id'), 'item');
        $validated = $request->validate((new StoreHighlightRequest)->rules());

        $highlight = app(CreateHighlight::class)->handle(
            $item,
            quote: $validated['quote'],
            prefix: $validated['prefix'] ?? null,
            suffix: $validated['suffix'] ?? null,
            position: (int) $validated['position'],
            note: $validated['note'] ?? null,
        );

        return Response::structured(['highlight' => $this->plain(HighlightResource::make($highlight->refresh()))]);
    }

    private function updateNote(Request $request, User $user): ResponseFactory
    {
        $highlight = $this->highlight($user, 'update', $this->id($request));
        $validated = $request->validate((new UpdateHighlightRequest)->rules());

        app(UpdateHighlightNote::class)->handle($highlight, $validated['note']);

        return Response::structured(['highlight' => $this->plain(HighlightResource::make($highlight->refresh()))]);
    }

    private function saveToLiterature(Request $request, User $user): ResponseFactory
    {
        $highlight = $this->highlight($user, 'update', $this->id($request));
        $item = $highlight->item;
        $validated = $request->validate(SaveHighlightToLiteratureNote::rules($user, $item));

        $note = app(SaveHighlightToLiteratureNote::class)->handle($user, $highlight, $item, $validated);

        return Response::structured([
            'literature_note' => $this->plain(LiteratureNoteResource::make($note->load(['item:id,title,url', 'references']))),
        ]);
    }

    /**
     * A highlight on an item still in the library, which the user may act on.
     *
     * @throws AuthorizationException
     */
    private function highlight(User $user, string $ability, int $id): Highlight
    {
        $highlight = Highlight::query()->with('item')->find($id);

        if ($highlight === null || $highlight->item === null) {
            throw $this->notFound('highlight', $id);
        }

        $this->authorize($user, $ability, $highlight, 'highlight', $id);

        return $highlight;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['create', 'update_note', 'save_to_literature'])->required(),
            'id' => $schema->integer()->description('The highlight, for update_note and save_to_literature.'),
            'item_id' => $schema->integer()->description('For create: the item to highlight.'),
            'quote' => $schema->string()->max(10000)->description('For create: the exact highlighted text.'),
            'prefix' => $schema->string()->max(255)->description('For create: the text just before the quote.'),
            'suffix' => $schema->string()->max(255)->description('For create: the text just after the quote.'),
            'position' => $schema->integer()->min(0)->description('For create: the quote\'s character offset in the item\'s text.'),
            'note' => $schema->string()->max(20000)->nullable()->description('For create and update_note: Kevin\'s note on the highlight.'),
            'note_id' => $schema->integer()->description('For save_to_literature: an existing Literature note about the same item. Leave out to start a new one.'),
            'title' => $schema->string()->max(200)->description('For save_to_literature: the new Literature note\'s title (required without note_id).'),
            'body' => $schema->string()->max(20000)->description('For save_to_literature: the new Literature note\'s summary.'),
            'point' => $schema->string()->max(20000)->description('For save_to_literature: the author\'s point in this passage.'),
            'context' => $schema->string()->max(20000)->description('For save_to_literature: the context around the passage.'),
            'response' => $schema->string()->max(20000)->description('For save_to_literature: Kevin\'s response to the passage.'),
        ];
    }
}
