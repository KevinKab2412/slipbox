<?php

namespace App\Actions\Highlights;

use App\Models\Highlight;

/**
 * Removes a highlight for good. Notes that quote it keep their copy of the passage.
 */
class DeleteHighlight
{
    public function handle(Highlight $highlight): void
    {
        $highlight->delete();
    }
}
