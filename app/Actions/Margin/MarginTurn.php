<?php

namespace App\Actions\Margin;

use App\Models\NoteThread;

/**
 * The result of asking the margin: how it ended, and the thread the turn was saved to, if any.
 */
final readonly class MarginTurn
{
    public function __construct(
        public MarginOutcome $outcome,
        public ?NoteThread $thread = null,
        public ?string $reply = null,
    ) {}
}
