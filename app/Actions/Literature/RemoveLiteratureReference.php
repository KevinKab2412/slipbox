<?php

namespace App\Actions\Literature;

use App\Models\Note;
use App\Models\NoteReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Removes a saved passage from a Literature note, which always keeps at least one.
 */
class RemoveLiteratureReference
{
    /**
     * @throws ValidationException when it is the note's last passage
     */
    public function handle(Note $note, NoteReference $reference): void
    {
        DB::transaction(function () use ($note, $reference): void {
            $lockedNote = Note::query()->lockForUpdate()->findOrFail($note->id);
            $attached = $lockedNote->references()->findOrFail($reference->id);

            if ($lockedNote->references()->count() <= 1) {
                throw ValidationException::withMessages(['reference' => 'A Literature note needs at least one saved passage.']);
            }

            $attached->delete();
        });
    }
}
