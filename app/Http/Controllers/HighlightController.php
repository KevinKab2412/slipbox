<?php

namespace App\Http\Controllers;

use App\Actions\Highlights\CreateHighlight;
use App\Actions\Highlights\DeleteHighlight;
use App\Actions\Highlights\UpdateHighlightNote;
use App\Http\Requests\StoreHighlightRequest;
use App\Http\Requests\UpdateHighlightRequest;
use App\Models\Highlight;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class HighlightController extends Controller
{
    public function store(StoreHighlightRequest $request, Item $item, CreateHighlight $createHighlight): RedirectResponse
    {
        Gate::authorize('update', $item);

        $highlight = $createHighlight->handle(
            $item,
            quote: $request->validated('quote'),
            prefix: $request->validated('prefix'),
            suffix: $request->validated('suffix'),
            position: $request->integer('position'),
            note: $request->validated('note'),
        );

        Inertia::flash('highlightId', $highlight->id);

        return back();
    }

    public function update(UpdateHighlightRequest $request, Highlight $highlight, UpdateHighlightNote $updateNote): RedirectResponse
    {
        Gate::authorize('update', $highlight);

        $updateNote->handle($highlight, $request->validated('note'));

        return back();
    }

    public function destroy(Highlight $highlight, DeleteHighlight $deleteHighlight): RedirectResponse
    {
        Gate::authorize('delete', $highlight);

        $deleteHighlight->handle($highlight);

        return back();
    }
}
