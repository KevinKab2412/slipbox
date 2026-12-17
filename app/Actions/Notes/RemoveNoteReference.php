<?php

namespace App\Actions\Notes;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\NoteReference;

/**
 * Removes a passage from a draft note. Filed notes keep their passages.
 */
class RemoveNoteReference
{
    public static function allows(Note $note, NoteReference $reference): bool
    {
        return $note->type === NoteType::Atomic && $note->filed_at === null && $reference->note_id === $note->id;
    }

    public function handle(NoteReference $reference): void
    {
        $reference->delete();
    }
}
