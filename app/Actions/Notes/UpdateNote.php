<?php

namespace App\Actions\Notes;

use App\Models\Note;

/**
 * Edits a note's title and body. A blank title clears it.
 */
class UpdateNote
{
    /**
     * @param  array{title?: string|null, body?: string|null}  $validated  validated by UpdateNoteRequest
     */
    public function handle(Note $note, array $validated): void
    {
        $note->update([
            ...$validated,
            ...(array_key_exists('title', $validated) ? ['title' => trim((string) $validated['title']) ?: null] : []),
        ]);
    }
}
