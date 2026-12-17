<?php

namespace App\Actions\Notes;

use App\Models\Note;

/**
 * Deletes a note or a Literature note for good, with its links, passages and margin threads.
 */
class DeleteNote
{
    public function handle(Note $note): void
    {
        $note->delete();
    }
}
