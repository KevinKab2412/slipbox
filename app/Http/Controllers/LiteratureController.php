<?php

namespace App\Http\Controllers;

use App\Actions\Literature\RemoveLiteratureReference;
use App\Actions\Literature\SaveHighlightToLiteratureNote;
use App\Actions\Literature\UpdateLiteratureNote;
use App\Actions\Notes\DeleteNote;
use App\Enums\NoteType;
use App\Http\Resources\LiteratureNoteResource;
use App\Models\Highlight;
use App\Models\Note;
use App\Models\NoteReference;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LiteratureController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('notes/Literature', [
            'literatureNotes' => LiteratureNoteResource::collection($request->user()->notes()
                ->where('type', NoteType::Literature)
                ->with(['item:id,title,url', 'references'])
                ->latest('updated_at')
                ->latest('id')
                ->get()),
        ]);
    }

    public function store(Request $request, Highlight $highlight, SaveHighlightToLiteratureNote $save): RedirectResponse
    {
        $item = $highlight->item;
        abort_if($item === null, 404);
        Gate::authorize('update', $highlight);

        $validated = $request->validate(SaveHighlightToLiteratureNote::rules($request->user(), $item));

        $save->handle($request->user(), $highlight, $item, $validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Highlight saved to Literature note.']);

        return back();
    }

    public function update(Request $request, Note $note, UpdateLiteratureNote $updateNote): RedirectResponse
    {
        $this->authorizeLiterature('update', $note);

        $updateNote->handle($note, $request->validate(UpdateLiteratureNote::rules()));

        return back();
    }

    public function destroy(Note $note, DeleteNote $deleteNote): RedirectResponse
    {
        $this->authorizeLiterature('delete', $note);
        $item = $note->item;
        $deleteNote->handle($note);

        return $item ? to_route('items.show', ['item' => $item, 'tab' => 'literature']) : to_route('notes.literature.index');
    }

    public function destroyReference(Note $note, NoteReference $reference, RemoveLiteratureReference $removeReference): RedirectResponse
    {
        $this->authorizeLiterature('update', $note);
        abort_unless($reference->note_id === $note->id, 404);

        $removeReference->handle($note, $reference);

        return back();
    }

    private function authorizeLiterature(string $ability, Note $note): void
    {
        Gate::authorize($ability, $note);
        abort_unless($note->type === NoteType::Literature, 404);
    }
}
