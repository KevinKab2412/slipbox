<?php

namespace App\Http\Controllers;

use App\Actions\Inbox\CaptureFleetingNote;
use App\Actions\Inbox\DevelopCapture;
use App\Actions\Inbox\LetGoCapture;
use App\Actions\Inbox\ListInbox;
use App\Actions\Inbox\RestoreCapture;
use App\Actions\Inbox\SetCaptureAside;
use App\Actions\Inbox\TurnCaptureIntoTask;
use App\Enums\NoteType;
use App\Http\Requests\StoreFleetingNoteRequest;
use App\Http\Resources\NoteResource;
use App\Models\Note;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fleeting notes: quick captures that wait in the Inbox until they're developed or let go.
 */
class InboxController extends Controller
{
    public function index(Request $request, ListInbox $listInbox): Response
    {
        ['now' => $notes, 'later' => $later] = $listInbox->handle($request->user());

        return Inertia::render('notes/Inbox', [
            'notes' => NoteResource::collection($notes),
            'later' => NoteResource::collection($later),
            'projects' => fn () => $request->user()->notes()
                ->where('type', NoteType::Project)
                ->orderBy('title')
                ->get(['id', 'title']),
        ]);
    }

    public function store(StoreFleetingNoteRequest $request, CaptureFleetingNote $capture): RedirectResponse
    {
        $capture->handle($request->user(), $request->validated('body'), $request->filled('item_id') ? $request->integer('item_id') : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kept in your Inbox.']);

        return back();
    }

    /**
     * Develop a fleeting note into a draft note. The capture is kept beside the draft, never
     * copied into it, so the note starts empty and is written in my own words.
     */
    public function develop(Note $note, DevelopCapture $develop): RedirectResponse
    {
        Gate::authorize('update', $note);

        $develop->handle($note);

        return to_route('notes.show', $note);
    }

    /**
     * Let a fleeting note go. Only captures can be let go this way; developed notes stay.
     */
    public function destroy(Note $note, LetGoCapture $letGo): RedirectResponse
    {
        Gate::authorize('delete', $note);

        $letGo->handle($note);

        return back();
    }

    public function later(Note $note, SetCaptureAside $setAside): RedirectResponse
    {
        Gate::authorize('update', $note);

        $setAside->handle($note);

        return back();
    }

    public function restore(Note $note, RestoreCapture $restore): RedirectResponse
    {
        Gate::authorize('update', $note);

        $restore->handle($note);

        return back();
    }

    public function task(Request $request, Note $note, TurnCaptureIntoTask $turnIntoTask): RedirectResponse
    {
        Gate::authorize('update', $note);
        abort_unless($note->type === NoteType::Fleeting, 404);

        $validated = $request->validate(TurnCaptureIntoTask::rules($note));

        $turnIntoTask->handle($note, (int) $validated['project_id'], $validated['body']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added to your Project actions.']);

        return back();
    }
}
