<?php

namespace App\Actions\Notes;

use App\Models\NoteLink;

/**
 * Removes a link between two notes.
 */
class UnlinkNotes
{
    public function handle(NoteLink $link): void
    {
        $link->delete();
    }
}
