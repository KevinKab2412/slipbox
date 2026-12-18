<?php

namespace App\Actions\Inbox;

use App\Enums\NoteType;
use App\Models\Note;
use Illuminate\Support\Facades\DB;

/**
 * Develops a fleeting note into a draft note. The capture is kept beside the draft, never copied into it,
 * so the note starts empty and is written in my own words.
 */
class DevelopCapture
{
    use LocksCapture;

    public function handle(Note $note): void
    {
        DB::transaction(function () use ($note): void {
            $capture = $this->lockCapture($note);
            $capture->update([
                'type' => NoteType::Atomic,
                'capture' => $capture->body,
                'body' => Note::Template,
                'title' => null,
                'later_at' => null,
            ]);
        });
    }
}
