<?php

namespace App\Mcp\Tools;

use App\Actions\Margin\MarginOutcome;
use App\Actions\Margin\MarginTurn;
use App\Actions\Margin\ReplyInMarginThread;
use App\Actions\Margin\StartMarginThread;
use App\Enums\NoteType;
use App\Enums\ThreadKind;
use App\Http\Requests\StoreNoteThreadRequest;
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

#[Name('margin_ai_ask')]
#[Description('Ask the margin, Slipbox\'s AI reader, about a passage of a note. Every call is a paid Anthropic model call. The margin questions Kevin\'s thinking and never writes the note; its reply is kept in a thread beside the note. action=start opens a thread on a passage of a note (quote is the passage, position its character offset in the body): kind=question asks the margin for a question Kevin should consider, kind=ask puts Kevin\'s own question, kind=nudge may answer with nothing (outcome silent). action=reply answers the margin in an open thread and returns its reply.')]
#[IsDestructive(false)]
#[IsOpenWorld]
class MarginAiAskTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        if ($this->action($request, ['start', 'reply']) === 'start') {
            $note = $this->note($user, 'update', $this->id($request, 'note_id'), NoteType::Atomic, 'note');
            $kind = $request->get('kind');
            $validated = $request->validate(
                StoreNoteThreadRequest::rulesFor(is_string($kind) ? ThreadKind::tryFrom($kind) : null),
                (new StoreNoteThreadRequest)->messages(),
            );

            return $this->respond(app(StartMarginThread::class)->handle(
                $note,
                kind: ThreadKind::from($validated['kind']),
                quote: $validated['quote'],
                prefix: $validated['prefix'] ?? null,
                suffix: $validated['suffix'] ?? null,
                position: (int) $validated['position'],
                question: $validated['question'] ?? null,
            ));
        }

        $id = $this->id($request, 'thread_id');
        $thread = NoteThread::query()->with('note')->find($id);

        if ($thread === null || $thread->resolved_at !== null) {
            throw $this->notFound('open margin thread', $id);
        }

        $this->authorize($user, 'update', $thread->note, 'open margin thread', $id);
        $validated = $request->validate(ReplyInMarginThread::rules());

        return $this->respond(app(ReplyInMarginThread::class)->handle($thread, $validated['body']));
    }

    private function respond(MarginTurn $turn): Response|ResponseFactory
    {
        if (in_array($turn->outcome, [MarginOutcome::NotConfigured, MarginOutcome::Failed], true)) {
            return Response::error((string) $turn->outcome->message());
        }

        return Response::structured([
            'outcome' => $turn->outcome->value,
            'thread_id' => $turn->thread?->id,
            'reply' => $turn->reply,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['start', 'reply'])->required(),
            'note_id' => $schema->integer()->description('For start: the note.'),
            'kind' => $schema->string()->enum(array_column(ThreadKind::cases(), 'value'))->description('For start: question, ask or nudge.'),
            'quote' => $schema->string()->max(4000)->description('For start: the passage of the note the thread is about.'),
            'prefix' => $schema->string()->max(200)->description('For start: the text just before the passage.'),
            'suffix' => $schema->string()->max(200)->description('For start: the text just after the passage.'),
            'position' => $schema->integer()->min(0)->description('For start: the passage\'s character offset in the note body.'),
            'question' => $schema->string()->max(1000)->description('For start with kind=ask: Kevin\'s question.'),
            'thread_id' => $schema->integer()->description('For reply: the open margin thread.'),
            'body' => $schema->string()->max(1000)->description('For reply: what Kevin says to the margin.'),
        ];
    }
}
