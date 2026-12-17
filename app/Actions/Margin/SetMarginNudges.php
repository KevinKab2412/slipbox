<?php

namespace App\Actions\Margin;

use App\Models\Note;

/**
 * Lets the margin nudge me while I write a note, or keeps it quiet until I ask.
 */
class SetMarginNudges
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
        ];
    }

    public function handle(Note $note, bool $enabled): void
    {
        $note->update(['nudges_enabled' => $enabled]);
    }
}
