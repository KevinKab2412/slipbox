<?php

namespace App\Actions\Margin;

use App\Models\NoteThread;

/**
 * Puts a margin thread away once it has done its job, or dismisses a nudge.
 */
class ResolveMarginThread
{
    public function handle(NoteThread $thread): void
    {
        $thread->update(['resolved_at' => now()]);
    }
}
