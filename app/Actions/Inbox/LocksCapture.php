<?php

namespace App\Actions\Inbox;

use App\Enums\NoteType;
use App\Models\Note;
use Illuminate\Database\Eloquent\ModelNotFoundException;

trait LocksCapture
{
    /**
     * Lock a capture still waiting in the Inbox.
     *
     * @throws ModelNotFoundException when the note is not a capture waiting in the Inbox
     */
    private function lockCapture(Note $note): Note
    {
        return Note::query()
            ->where('type', NoteType::Fleeting)
            ->whereNull('reviewed_at')
            ->lockForUpdate()
            ->findOrFail($note->id);
    }
}
