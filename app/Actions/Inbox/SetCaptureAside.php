<?php

namespace App\Actions\Inbox;

use App\Models\Note;
use Illuminate\Support\Facades\DB;

/**
 * Sets a capture aside for later, keeping when it was first set aside.
 */
class SetCaptureAside
{
    use LocksCapture;

    public function handle(Note $note): void
    {
        DB::transaction(function () use ($note): void {
            $capture = $this->lockCapture($note);
            $capture->update(['later_at' => $capture->later_at ?? now()]);
        });
    }
}
