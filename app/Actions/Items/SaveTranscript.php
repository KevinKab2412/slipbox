<?php

namespace App\Actions\Items;

use App\Enums\ItemKind;
use App\Enums\TranscriptStatus;
use App\Models\Item;
use App\Services\YouTube\YouTubeClient;
use Illuminate\Validation\ValidationException;

/**
 * Saves a transcript pasted in by hand, for videos whose transcript could not be fetched.
 */
class SaveTranscript
{
    /**
     * @throws ValidationException when the item is not a video
     */
    public function handle(Item $item, string $transcript): void
    {
        if ($item->kind !== ItemKind::Video) {
            throw ValidationException::withMessages(['transcript' => 'Only videos have transcripts.']);
        }

        $item->update([
            'transcript' => YouTubeClient::paragraphsFromText($transcript),
            'transcript_status' => TranscriptStatus::Pasted,
        ]);
    }
}
