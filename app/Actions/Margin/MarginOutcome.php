<?php

namespace App\Actions\Margin;

/**
 * How a turn in a note's margin ended.
 */
enum MarginOutcome: string
{
    /** The margin answered, and the turn was saved to the thread. */
    case Answered = 'answered';

    /** An automatic nudge was not due, so the margin was not asked. */
    case NotDue = 'not_due';

    /** A nudge found nothing worth asking, so no thread was started. */
    case Silent = 'silent';

    /** No Anthropic API key is set, so the margin cannot answer. */
    case NotConfigured = 'not_configured';

    /** The model call failed. */
    case Failed = 'failed';

    public function message(): ?string
    {
        return match ($this) {
            self::NotConfigured => 'The margin needs an ANTHROPIC_API_KEY in .env before it can answer.',
            self::Failed => 'The margin couldn\'t answer just now. Try again in a moment.',
            self::Silent => 'Nothing worth asking here yet. Keep writing.',
            default => null,
        };
    }
}
