<?php

namespace App\Actions\Margin;

use App\Ai\Agents\MarginAgent;
use App\Enums\ThreadKind;
use App\Models\Note;
use Throwable;

/**
 * Starts a margin thread about a passage of a note: a ⌘↵ question, an Ask, or a nudge that may stay silent.
 * Each call prompts the margin's AI model, unless an automatic nudge is not due. The reply is kept beside the
 * note and never written into it.
 */
class StartMarginThread
{
    /**
     * How long an automatic nudge waits after the last one before it may speak again.
     */
    private const int NudgeCooldownMinutes = 3;

    /**
     * @param  string  $quote  the passage the thread is about
     * @param  string|null  $question  my own question, for an Ask
     * @param  bool  $automatic  a nudge sent while writing, which speaks only when due
     */
    public function handle(
        Note $note,
        ThreadKind $kind,
        string $quote,
        ?string $prefix,
        ?string $suffix,
        int $position,
        ?string $question = null,
        bool $automatic = false,
    ): MarginTurn {
        if ($automatic && ! $this->mayNudge($note)) {
            return new MarginTurn(MarginOutcome::NotDue);
        }

        if (! MarginAgent::isConfigured()) {
            return new MarginTurn(MarginOutcome::NotConfigured);
        }

        $quote = trim($quote);
        $prompt = match ($kind) {
            ThreadKind::Question => 'Here is what I just wrote. What should I ask myself about it?',
            ThreadKind::Ask => trim((string) $question),
            ThreadKind::Nudge => 'Is anything here worth a question?',
        };

        try {
            $reply = trim((string) (new MarginAgent($note, $kind, $quote))->prompt($prompt));
        } catch (Throwable $exception) {
            report($exception);

            return new MarginTurn(MarginOutcome::Failed);
        }

        if ($kind === ThreadKind::Nudge && ($reply === '' || str_starts_with($reply, MarginAgent::Silent))) {
            return new MarginTurn(MarginOutcome::Silent);
        }

        $thread = $note->threads()->create([
            'kind' => $kind,
            'quote' => $quote,
            'prefix' => (string) $prefix,
            'suffix' => (string) $suffix,
            'position' => $position,
        ]);

        $thread->messages()->createMany([
            ['role' => 'user', 'content' => $prompt],
            ['role' => 'assistant', 'content' => $reply],
        ]);

        return new MarginTurn(MarginOutcome::Answered, $thread, $reply);
    }

    /**
     * Whether an automatic nudge may speak: nudges are on, none is open, and the last was a while ago.
     */
    private function mayNudge(Note $note): bool
    {
        if (! $note->nudges_enabled) {
            return false;
        }

        $nudges = $note->threads()->where('kind', ThreadKind::Nudge);

        return ! (clone $nudges)->whereNull('resolved_at')->exists()
            && ! (clone $nudges)->where('created_at', '>', now()->subMinutes(self::NudgeCooldownMinutes))->exists();
    }
}
