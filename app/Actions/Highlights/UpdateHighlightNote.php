<?php

namespace App\Actions\Highlights;

use App\Models\Highlight;

/**
 * Replaces the note written beside a highlight.
 */
class UpdateHighlightNote
{
    public function handle(Highlight $highlight, ?string $note): void
    {
        $highlight->update(['note' => $note]);
    }
}
