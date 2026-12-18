<?php

namespace App\Actions\Index;

use App\Models\IndexEntry;
use App\Models\User;

/**
 * Adds a keyword to the Index, pointing at a note where a line of thought begins.
 */
class AddIndexEntry
{
    public function handle(User $user, string $keyword, int $noteId): IndexEntry
    {
        return $user->indexEntries()->create(['keyword' => $keyword, 'note_id' => $noteId]);
    }
}
