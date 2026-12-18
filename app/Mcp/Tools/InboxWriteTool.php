<?php

namespace App\Mcp\Tools;

use App\Actions\Inbox\CaptureFleetingNote;
use App\Actions\Inbox\DevelopCapture;
use App\Actions\Inbox\RestoreCapture;
use App\Actions\Inbox\SetCaptureAside;
use App\Actions\Inbox\TurnCaptureIntoTask;
use App\Enums\NoteType;
use App\Http\Requests\StoreFleetingNoteRequest;
use App\Http\Resources\NoteResource;
use App\Models\Note;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('inbox_write')]
#[Description('Work the Inbox of fleeting notes. action=capture keeps a quick thought in the Inbox (body; item_id ties it to a library item). action=develop turns a capture into a draft note, keeping the capture beside an empty draft to be written in Kevin\'s own words. action=set_aside moves a capture to later; action=restore brings it back. action=to_task turns a capture into an action (body) on a project (project_id), taking it out of the Inbox.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class InboxWriteTool extends SlipboxTool
{
    private const array Actions = ['capture', 'develop', 'set_aside', 'restore', 'to_task'];

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $action = $this->action($request, self::Actions);

        if ($action === 'capture') {
            $validated = $request->validate(StoreFleetingNoteRequest::rulesFor($user));
            $note = app(CaptureFleetingNote::class)->handle($user, $validated['body'], isset($validated['item_id']) ? (int) $validated['item_id'] : null);

            return Response::structured(['capture' => $this->plain(new NoteResource($note->refresh()))]);
        }

        // Turning a capture into a task again is harmless, so a capture already taken out of the Inbox is found for it.
        $capture = $action === 'to_task'
            ? $this->note($user, 'update', $this->id($request), NoteType::Fleeting, 'Inbox capture')
            : $this->capture($user, $this->id($request));

        match ($action) {
            'develop' => app(DevelopCapture::class)->handle($capture),
            'set_aside' => app(SetCaptureAside::class)->handle($capture),
            'restore' => app(RestoreCapture::class)->handle($capture),
            default => $this->turnIntoTask($request, $capture),
        };

        $capture->refresh();

        return Response::structured([
            'id' => $capture->id,
            'type' => $capture->type->value,
            'in_inbox' => $capture->type === NoteType::Fleeting && $capture->reviewed_at === null,
            'set_aside' => $capture->later_at !== null,
        ]);
    }

    private function turnIntoTask(Request $request, Note $capture): void
    {
        $validated = $request->validate(TurnCaptureIntoTask::rules($capture));

        app(TurnCaptureIntoTask::class)->handle($capture, (int) $validated['project_id'], $validated['body']);
    }

    /**
     * A capture still waiting in the Inbox, which the user may act on.
     *
     * @throws AuthorizationException
     */
    private function capture(User $user, int $id): Note
    {
        $note = $this->note($user, 'update', $id, NoteType::Fleeting, 'Inbox capture');

        if ($note->reviewed_at !== null) {
            throw $this->notFound('Inbox capture', $id);
        }

        return $note;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(self::Actions)->required(),
            'id' => $schema->integer()->description('The capture, for every action but capture.'),
            'body' => $schema->string()->max(5000)->description('For capture: the thought. For to_task: the action\'s wording.'),
            'item_id' => $schema->integer()->description('For capture: the library item the thought is about.'),
            'project_id' => $schema->integer()->description('For to_task: the project, from inbox_read.'),
        ];
    }
}
