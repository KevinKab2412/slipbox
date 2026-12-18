<?php

namespace App\Actions\Inbox;

use App\Models\Note;
use Illuminate\Support\Facades\DB;

/**
 * Lets a fleeting note go, deleting it for good. Only captures still in the Inbox can be let go this way.
 */
class LetGoCapture
{
    use LocksCapture;

    public function handle(Note $note): void
    {
        DB::transaction(fn () => $this->lockCapture($note)->delete());
    }
}
