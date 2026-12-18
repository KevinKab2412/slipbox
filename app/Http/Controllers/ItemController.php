<?php

namespace App\Http\Controllers;

use App\Actions\Feeds\FeedSubscription;
use App\Actions\Items\DeleteItem;
use App\Actions\Items\QueueContentFetch;
use App\Actions\Items\SaveLink;
use App\Actions\Items\UpdateItem;
use App\Http\Controllers\Concerns\RespondsToFeedSubscriptions;
use App\Http\Requests\ClipUrlRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Http\Resources\HighlightResource;
use App\Http\Resources\ItemResource;
use App\Http\Resources\LiteratureNoteResource;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    use RespondsToFeedSubscriptions;

    /**
     * Save a link to the library. A YouTube channel link subscribes to the channel's feed instead.
     */
    public function store(ClipUrlRequest $request, SaveLink $saveLink): RedirectResponse
    {
        $saved = $saveLink->handle($request->user(), $request->validated('url'), $request->validated('title'));

        if ($saved instanceof FeedSubscription) {
            return $this->subscribed($saved);
        }

        if ($request->boolean('from_bookmarklet')) {
            return to_route('save.done', $saved);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved to your library.']);

        return back();
    }

    public function show(Item $item, QueueContentFetch $queueContentFetch): Response
    {
        Gate::authorize('view', $item);

        $queueContentFetch->handle($item);

        $item->load('feed');

        return Inertia::render('items/Show', [
            'item' => ItemResource::make($item),
            'highlights' => fn () => HighlightResource::collection($item->highlights()->with('developedInto')->get()),
            'literatureNotes' => fn () => LiteratureNoteResource::collection($item->literatureNotes()
                ->with(['references', 'developedNotes:id,origin_note_id,title'])
                ->latest('updated_at')
                ->latest('id')
                ->get()),
        ]);
    }

    public function update(UpdateItemRequest $request, Item $item, UpdateItem $updateItem): RedirectResponse
    {
        Gate::authorize('update', $item);

        $updateItem->handle($item, $request->validated());

        return back();
    }

    /**
     * Delete an item. Deleting one that is already deleted (from a stale page or a repeated click) is harmless.
     */
    public function destroy(Request $request, Item $item, DeleteItem $deleteItem): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $deleteItem->handle($item);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deleted.']);

        return $request->boolean('leave') ? to_route('library') : back();
    }
}
