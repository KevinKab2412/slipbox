<?php

namespace App\Http\Controllers;

use App\Actions\Notes\CreateNote;
use App\Actions\Notes\DeleteNote;
use App\Actions\Notes\DescribeNote;
use App\Actions\Notes\DevelopLiteratureNote;
use App\Actions\Notes\FileNote;
use App\Actions\Notes\RemoveNoteReference;
use App\Actions\Notes\UpdateNote;
use App\Enums\NoteType;
use App\Http\Requests\UpdateNoteRequest;
use App\Http\Resources\NoteNeighbourhoodResource;
use App\Http\Resources\NoteResource;
use App\Models\Note;
use App\Models\NoteReference;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notes in the slip-box: each states one idea in my own words, starts as a draft, and is filed
 * once it has a title, an idea and a place.
 */
class NoteController extends Controller
{
    public function index(Request $request): Response
    {
        $notes = $request->user()->notes()
            ->where('type', NoteType::Atomic)
            ->orderByRaw('filed_at is not null')
            ->latest('updated_at')
            ->latest('id')
            ->get();

        return Inertia::render('notes/Index', [
            'notes' => NoteResource::collection($notes),
        ]);
    }

    /**
     * Start a draft, optionally titled, or continuing the line of thought after another note.
     */
    public function store(Request $request, CreateNote $createNote): RedirectResponse
    {
        $note = $createNote->handle($request->user(), $request->validate(CreateNote::rules($request->user())));

        return to_route('notes.show', $note);
    }

    public function developLiterature(Request $request, Note $note, DevelopLiteratureNote $develop): RedirectResponse
    {
        Gate::authorize('view', $note);

        abort_unless($note->type === NoteType::Literature, 404);

        $atomic = $develop->handle($request->user(), $note);

        return to_route('notes.show', $atomic);
    }

    public function destroyReference(Note $note, NoteReference $reference, RemoveNoteReference $removeReference): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless(RemoveNoteReference::allows($note, $reference), 404);

        $removeReference->handle($reference);

        return back();
    }

    public function show(Note $note, DescribeNote $describe): Response
    {
        Gate::authorize('view', $note);

        abort_unless($note->type === NoteType::Atomic, 404);

        $note->load(['item', 'origin.item']);

        return Inertia::render('notes/Show', [
            'note' => new NoteResource($note),
            'missingForFiling' => $note->missingForFiling(),
            'neighbourhood' => new NoteNeighbourhoodResource($note),
            'origin' => $note->origin ? [
                'id' => $note->origin->id,
                'title' => $note->origin->title,
                'item_id' => $note->origin->item?->id,
            ] : null,
            'references' => $describe->references($note),
            'threads' => fn () => $describe->openThreads($note),
            'marginReady' => NoteThreadController::isConfigured(),
            'nearby' => fn () => $note->filed_at === null && $note->missingForFiling() !== [] ? $note->nearby()->map(NoteNeighbourhoodResource::brief(...)) : [],
        ]);
    }

    public function update(UpdateNoteRequest $request, Note $note, UpdateNote $updateNote): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless($note->type === NoteType::Atomic, 404);

        $updateNote->handle($note, $request->validated());

        return back();
    }

    /**
     * File a note in the slip-box once it has everything it needs.
     */
    public function file(Note $note, FileNote $fileNote): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless($note->type === NoteType::Atomic, 404);

        $fileNote->handle($note);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Filed in your slip-box.']);

        return back();
    }

    public function destroy(Note $note, DeleteNote $deleteNote): RedirectResponse
    {
        Gate::authorize('delete', $note);

        abort_unless($note->type === NoteType::Atomic, 404);

        $deleteNote->handle($note);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Note deleted.']);

        return to_route('notes.index');
    }
}
