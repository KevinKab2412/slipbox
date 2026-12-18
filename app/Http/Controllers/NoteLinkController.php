<?php

namespace App\Http\Controllers;

use App\Actions\LinkNotes;
use App\Actions\Notes\UnlinkNotes;
use App\Enums\NoteRelation;
use App\Enums\NoteType;
use App\Http\Requests\StoreNoteLinkRequest;
use App\Models\Note;
use App\Models\NoteLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Links between notes: where a note sits (up, next, same level) and the connections it makes.
 */
class NoteLinkController extends Controller
{
    public function store(StoreNoteLinkRequest $request, Note $note, LinkNotes $linkNotes): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless($note->type === NoteType::Atomic, 404);

        $linkNotes->handle(
            $note,
            Note::findOrFail($request->integer('to_note_id')),
            $request->enum('relation', NoteRelation::class) ?? NoteRelation::Same,
            $request->validated('reason'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Connected.']);

        return back();
    }

    public function destroy(NoteLink $link, UnlinkNotes $unlink): RedirectResponse
    {
        Gate::authorize('update', $link->from);

        $unlink->handle($link);

        return back();
    }
}
