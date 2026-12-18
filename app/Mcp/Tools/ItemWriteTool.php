<?php

namespace App\Mcp\Tools;

use App\Actions\Feeds\FeedSubscription;
use App\Actions\Items\QueueContentFetch;
use App\Actions\Items\RetryTranscript;
use App\Actions\Items\SaveLink;
use App\Actions\Items\SaveTranscript;
use App\Actions\Items\UpdateItem;
use App\Enums\ItemLocation;
use App\Http\Requests\ClipUrlRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Http\Requests\UpdateTranscriptRequest;
use App\Http\Resources\FeedResource;
use App\Http\Resources\ItemSummaryResource;
use App\Models\Item;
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

#[Name('item_write')]
#[Description('Save and edit library items. action=clip saves a URL to the top of the library and queues fetching its content (a YouTube channel URL subscribes to its feed instead; saving a deleted or archived link brings it back). action=update moves an item (location library or archive) and/or replaces Kevin\'s note on it and/or merges source_overview sections (capture, questions, follow_up). action=save_transcript stores a pasted transcript for a video. action=retry_transcript queues another try at a video transcript that could not be found. action=refetch queues fetching an item\'s full content when it still needs it.')]
#[IsDestructive(false)]
#[IsOpenWorld]
class ItemWriteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        return match ($this->action($request, ['clip', 'update', 'save_transcript', 'retry_transcript', 'refetch'])) {
            'clip' => $this->clip($request, $user),
            'update' => $this->update($request, $user),
            'save_transcript' => $this->saveTranscript($request, $user),
            'retry_transcript' => $this->retryTranscript($request, $user),
            default => $this->refetch($request, $user),
        };
    }

    private function clip(Request $request, User $user): ResponseFactory
    {
        $clip = new ClipUrlRequest;
        $input = $request->all();
        $input['url'] = is_string($input['url'] ?? null) ? ClipUrlRequest::normalizeUrl($input['url']) : ($input['url'] ?? null);
        $validated = Validator::validate($input, $clip->rules(), $clip->messages());

        $saved = app(SaveLink::class)->handle($user, $validated['url'], $validated['title'] ?? null);

        if ($saved instanceof FeedSubscription) {
            return Response::structured([
                'saved_as' => 'feed_subscription',
                'already_following' => $saved->alreadyFollowing,
                'feed' => $this->plain(FeedResource::make($saved->feed)),
                'library_count' => $saved->libraryCount,
            ]);
        }

        return Response::structured([
            'saved_as' => 'item',
            'item' => $this->plain(ItemSummaryResource::make($saved->refresh())),
        ]);
    }

    private function update(Request $request, User $user): Response|ResponseFactory
    {
        $item = $this->find($user, 'update', Item::class, $this->id($request), 'item');
        $changes = $request->validate((new UpdateItemRequest)->rules());

        if ($changes === []) {
            return Response::error('Give at least one of location, note or source_overview to change.');
        }

        app(UpdateItem::class)->handle($item, $changes);
        $item->refresh();

        return Response::structured([
            'item' => [
                ...$this->plain(ItemSummaryResource::make($item)),
                'note' => $item->note,
                'source_overview' => $item->source_overview,
            ],
        ]);
    }

    private function saveTranscript(Request $request, User $user): ResponseFactory
    {
        $item = $this->find($user, 'update', Item::class, $this->id($request), 'item');
        $validated = $request->validate((new UpdateTranscriptRequest)->rules());

        app(SaveTranscript::class)->handle($item, $validated['transcript']);

        return Response::structured([
            'id' => $item->id,
            'transcript_status' => $item->refresh()->transcript_status?->value,
            'paragraphs' => count($item->transcript ?? []),
        ]);
    }

    private function retryTranscript(Request $request, User $user): ResponseFactory
    {
        $item = $this->find($user, 'update', Item::class, $this->id($request), 'item');

        $queued = app(RetryTranscript::class)->handle($item);

        return Response::structured([
            'id' => $item->id,
            'queued' => $queued,
            'message' => $queued ? 'Fetching the transcript again.' : 'The transcript was not marked unavailable, so nothing was queued.',
        ]);
    }

    private function refetch(Request $request, User $user): ResponseFactory
    {
        $item = $this->find($user, 'update', Item::class, $this->id($request), 'item');

        $queued = app(QueueContentFetch::class)->handle($item);

        return Response::structured([
            'id' => $item->id,
            'queued' => $queued,
            'fetch_status' => $item->refresh()->fetch_status->value,
            'message' => $queued
                ? 'Fetching the full content in the background.'
                : 'The item does not need fetching: it already has its content, is still being fetched, or failed (save the link again to retry a failed fetch).',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['clip', 'update', 'save_transcript', 'retry_transcript', 'refetch'])->required(),
            'id' => $schema->integer()->description('The item, for every action but clip.'),
            'url' => $schema->string()->max(2048)->description('For clip: the web address. A bare example.com/post gets https:// added.'),
            'title' => $schema->string()->max(1000)->description('For clip: an optional title, used until the page is fetched.'),
            'location' => $schema->string()->enum(array_column(ItemLocation::cases(), 'value'))->description('For update: move the item to the library or the archive.'),
            'note' => $schema->string()->max(20000)->nullable()->description('For update: replaces Kevin\'s note on the item; null clears it.'),
            'source_overview' => $schema->object([
                'capture' => $schema->string()->max(20000)->nullable(),
                'questions' => $schema->string()->max(20000)->nullable(),
                'follow_up' => $schema->string()->max(20000)->nullable(),
            ])->description('For update: overview sections to replace; sections left out keep their text.'),
            'transcript' => $schema->string()->max(500000)->description('For save_transcript: the transcript text.'),
        ];
    }
}
