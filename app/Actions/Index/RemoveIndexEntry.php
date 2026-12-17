<?php

namespace App\Actions\Index;

use App\Models\IndexEntry;

/**
 * Removes a keyword's pointer to a note from the Index. The note stays.
 */
class RemoveIndexEntry
{
    public function handle(IndexEntry $entry): void
    {
        $entry->delete();
    }
}
