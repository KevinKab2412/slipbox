<?php

namespace App\Actions\Inbox;

use App\Models\Note;
use Illuminate\Support\Facades\DB;

/**
 * Brings a capture set aside for later back to the top of the Inbox.
 */
class RestoreCapture
{
    use LocksCapture;

    public function handle(Note $note): void
    {
        DB::transaction(fn () => $this->lockCapture($note)->update(['later_at' => null]));
    }
}
