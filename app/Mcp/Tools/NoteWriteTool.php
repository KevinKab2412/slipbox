<?php

namespace App\Mcp\Tools;

use App\Actions\LinkNotes;
use App\Actions\Margin\ResolveMarginThread;
use App\Actions\Margin\SetMarginNudges;
use App\Actions\Notes\CreateNote;
use App\Actions\Notes\DevelopLiteratureNote;
use App\Actions\Notes\FileNote;
use App\Actions\Notes\UpdateNote;
use App\Enums\NoteRelation;
use App\Enums\NoteType;
use App\Http\Requests\StoreNoteLinkRequest;
use App\Http\Requests\UpdateNoteRequest;
use App\Http\Resources\NoteResource;
use App\Models\Note;
use App\Models\NoteThread;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('note_write')]
#[Description('Write in the slip-box. action=create starts a draft (optional title; after=<note id> continues that note\'s line of thought). action=develop_literature starts a draft from a Literature note (id), carrying its passages over. action=update replaces a note\'s title and/or body (Markdown with "## Idea" and "## Reasoning / example" sections; a blank title clears it). action=file files a note once it has a title, an idea and a place, or says what it still needs. action=link links a note (id) to another (to_note_id): relation up (goes under), next (comes after), same (beside), or a connection (supports, challenges, qualifies, extends, parallels) which needs a one-sentence reason; a new up or next replaces the old one. action=set_nudges turns the margin\'s automatic nudges on or off for a note. action=resolve_thread puts a margin thread away.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class NoteWriteTool extends SlipboxTool
{
    private const array Actions = ['create', 'develop_literature', 'update', 'file', 'link', 'set_nudges', 'resolve_thread'];

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        return match ($this->action($request, self::Actions)) {
            'create' => $this->created(app(CreateNote::class)->handle($user, $request->validate(CreateNote::rules($user)))),
            'develop_literature' => $this->created(app(DevelopLiteratureNote::class)->handle(
                $user,
                $this->note($user, 'view', $this->id($request), NoteType::Literature, 'Literature note'),
            )),
            'update' => $this->update($request, $user),
            'file' => $this->file($request, $user),
            'link' => $this->link($request, $user),
            'set_nudges' => $this->setNudges($request, $user),
            default => $this->resolveThread($request, $user),
        };
    }

    private function created(Note $note): ResponseFactory
    {
        return Response::structured([
            'note' => $this->plain(new NoteResource($note->refresh())),
            'missing_for_filing' => $note->missingForFiling(),
        ]);
    }

    private function update(Request $request, User $user): Response|ResponseFactory
    {
        $note = $this->note($user, 'update', $this->id($request), NoteType::Atomic, 'note');
        $validated = $request->validate((new UpdateNoteRequest)->rules());

        if ($validated === []) {
            return Response::error('Give a title or a body to change.');
        }

        app(UpdateNote::class)->handle($note, $validated);

        return $this->created($note);
    }

    private function file(Request $request, User $user): ResponseFactory
    {
        $note = $this->note($user, 'update', $this->id($request), NoteType::Atomic, 'note');

        app(FileNote::class)->handle($note);

        return Response::structured(['filed' => true, 'note' => $this->plain(new NoteResource($note->refresh()))]);
    }

    private function link(Request $request, User $user): ResponseFactory
    {
        $note = $this->note($user, 'update', $this->id($request), NoteType::Atomic, 'note');
        $relation = $request->get('relation');
        $validated = $request->validate(StoreNoteLinkRequest::rulesFor(
            $user,
            $note,
            is_string($relation) ? NoteRelation::tryFrom($relation) : null,
        ), (new StoreNoteLinkRequest)->messages());

        $link = app(LinkNotes::class)->handle(
            $note,
            Note::query()->findOrFail((int) $validated['to_note_id']),
            NoteRelation::from($validated['relation']),
            $validated['reason'] ?? null,
        );

        return Response::structured([
            'link' => [
                'id' => $link->id,
                'from_note_id' => $link->from_note_id,
                'to_note_id' => $link->to_note_id,
                'relation' => $link->relation->value,
                'reason' => $link->reason,
            ],
        ]);
    }

    private function setNudges(Request $request, User $user): ResponseFactory
    {
        $note = $this->note($user, 'update', $this->id($request), NoteType::Atomic, 'note');
        $validated = $request->validate(SetMarginNudges::rules());

        app(SetMarginNudges::class)->handle($note, (bool) $validated['enabled']);

        return Response::structured(['id' => $note->id, 'nudges_enabled' => $note->refresh()->nudges_enabled]);
    }

    private function resolveThread(Request $request, User $user): ResponseFactory
    {
        $id = $this->id($request, 'thread_id');
        $thread = NoteThread::query()->with('note')->find($id);

        if ($thread === null) {
            throw $this->notFound('margin thread', $id);
        }

        $this->authorize($user, 'update', $thread->note, 'margin thread', $id);

        app(ResolveMarginThread::class)->handle($thread);

        return Response::structured(['resolved' => true, 'thread_id' => $thread->id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(self::Actions)->required(),
            'id' => $schema->integer()->description('The note (a Literature note for develop_literature). Not used by create or resolve_thread.'),
            'title' => $schema->string()->max(200)->nullable()->description('For create and update: the note\'s title, a claim.'),
            'after' => $schema->integer()->description('For create: the note whose line of thought the draft continues.'),
            'body' => $schema->string()->max(50000)->nullable()->description('For update: the whole note body in Markdown.'),
            'to_note_id' => $schema->integer()->description('For link: the note to link to.'),
            'relation' => $schema->string()->enum(array_column(NoteRelation::cases(), 'value'))->description('For link: how the note relates to the other.'),
            'reason' => $schema->string()->max(280)->description('For link: why, in one sentence. Required for connections.'),
            'enabled' => $schema->boolean()->description('For set_nudges: whether the margin may nudge while Kevin writes.'),
            'thread_id' => $schema->integer()->description('For resolve_thread: the margin thread.'),
        ];
    }
}
