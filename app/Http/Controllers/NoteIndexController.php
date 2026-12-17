<?php

namespace App\Http\Controllers;

use App\Actions\Index\AddIndexEntry;
use App\Actions\Index\BuildKeywordIndex;
use App\Actions\Index\RemoveIndexEntry;
use App\Http\Requests\StoreIndexEntryRequest;
use App\Models\IndexEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Index: a few keywords, each leading to where a line of thought begins, and the loose ends
 * still waiting to be tied in.
 */
class NoteIndexController extends Controller
{
    public function index(Request $request, BuildKeywordIndex $index): Response
    {
        $user = $request->user();

        return Inertia::render('notes/Keywords', [
            'keywords' => $index->keywords($user),
            'looseEnds' => $index->looseEnds($user),
        ]);
    }

    public function store(StoreIndexEntryRequest $request, AddIndexEntry $addEntry): RedirectResponse
    {
        $addEntry->handle($request->user(), $request->validated('keyword'), $request->integer('note_id'));

        return back();
    }

    public function destroy(IndexEntry $entry, RemoveIndexEntry $removeEntry): RedirectResponse
    {
        Gate::authorize('delete', $entry);

        $removeEntry->handle($entry);

        return back();
    }
}
