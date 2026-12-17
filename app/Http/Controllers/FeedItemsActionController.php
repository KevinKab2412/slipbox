<?php

namespace App\Http\Controllers;

use App\Actions\Feeds\ApplyFeedItemAction;
use App\Enums\FeedItemAction;
use App\Http\Requests\FeedItemsActionRequest;
use App\Models\Feed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Archives or deletes a feed's items in the library: all of them, or a selection.
 */
class FeedItemsActionController extends Controller
{
    public function __invoke(FeedItemsActionRequest $request, Feed $feed, ApplyFeedItemAction $apply): RedirectResponse
    {
        Gate::authorize('update', $feed);

        $action = $request->enum('action', FeedItemAction::class) ?? FeedItemAction::Archive;

        $count = $apply->handle($feed, $action, $request->validated('scope') === 'selected'
            ? array_values(array_map(intval(...), $request->validated('ids')))
            : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => $action->pastTense().' '.$count.' '.Str::plural('item', $count).'.']);

        return back();
    }
}
