<?php

namespace App\Actions\Notes;

use App\Models\Note;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Files a note in the slip-box once it has a title, an idea and a place.
 */
class FileNote
{
    /**
     * @throws ValidationException when the note still lacks something it needs
     */
    public function handle(Note $note): void
    {
        $missing = $note->missingForFiling();

        if ($missing !== []) {
            $needs = [];

            foreach ($missing as $need) {
                $needs[] = match ($need) {
                    'title' => 'a title',
                    'idea' => 'an idea',
                    'place' => 'a place next to another note',
                };
            }

            throw ValidationException::withMessages([
                'note' => 'This note still needs '.Arr::join($needs, ', ', ' and ').'.',
            ]);
        }

        $note->update(['filed_at' => now()]);
    }
}
