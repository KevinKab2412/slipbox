<?php

namespace App\Http\Controllers;

use App\Actions\Margin\MarginOutcome;
use App\Actions\Margin\MarginTurn;
use App\Actions\Margin\ReplyInMarginThread;
use App\Actions\Margin\ResolveMarginThread;
use App\Actions\Margin\SetMarginNudges;
use App\Actions\Margin\StartMarginThread;
use App\Ai\Agents\MarginAgent;
use App\Enums\NoteType;
use App\Enums\ThreadKind;
use App\Http\Requests\StoreNoteThreadRequest;
use App\Models\Note;
use App\Models\NoteThread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Conversations in a note's margin. The margin's replies are stored here, beside the note, and are
 * never written into the note itself.
 */
class NoteThreadController extends Controller
{
    /**
     * Start a thread about a passage: a ⌘↵ question, an Ask, or a nudge that may stay silent.
     */
    public function store(StoreNoteThreadRequest $request, Note $note, StartMarginThread $startThread): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless($note->type === NoteType::Atomic, 404);

        $automatic = $request->boolean('automatic');
        $turn = $startThread->handle(
            $note,
            kind: $request->enum('kind', ThreadKind::class) ?? ThreadKind::Question,
            quote: $request->validated('quote'),
            prefix: $request->validated('prefix'),
            suffix: $request->validated('suffix'),
            position: $request->integer('position'),
            question: $request->validated('question'),
            automatic: $automatic,
        );

        if ($turn->outcome === MarginOutcome::Silent && ! $automatic) {
            Inertia::flash('toast', ['type' => 'info', 'message' => $turn->outcome->message()]);
        }

        return $this->respond($turn);
    }

    /**
     * Answer the margin and hear back.
     */
    public function reply(Request $request, NoteThread $thread, ReplyInMarginThread $reply): RedirectResponse
    {
        Gate::authorize('update', $thread->note);

        $validated = $request->validate(ReplyInMarginThread::rules());

        return $this->respond($reply->handle($thread, $validated['body']));
    }

    /**
     * Put a thread away once it has done its job, or dismiss a nudge.
     */
    public function resolve(NoteThread $thread, ResolveMarginThread $resolve): RedirectResponse
    {
        Gate::authorize('update', $thread->note);

        $resolve->handle($thread);

        return back();
    }

    /**
     * Let the margin nudge me while I write, or keep it quiet until I ask.
     */
    public function nudges(Request $request, Note $note, SetMarginNudges $setNudges): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless($note->type === NoteType::Atomic, 404);

        $validated = $request->validate(SetMarginNudges::rules());

        $setNudges->handle($note, (bool) $validated['enabled']);

        return back();
    }

    public static function isConfigured(): bool
    {
        return MarginAgent::isConfigured();
    }

    private function respond(MarginTurn $turn): RedirectResponse
    {
        if (in_array($turn->outcome, [MarginOutcome::NotConfigured, MarginOutcome::Failed], true)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $turn->outcome->message()]);
        }

        return back();
    }
}
