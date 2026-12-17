<?php

namespace App\Actions\Items;

use App\Enums\FetchStatus;
use App\Enums\ItemKind;
use App\Enums\TranscriptStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use Illuminate\Validation\ValidationException;

/**
 * Tries fetching a video's transcript again, for videos saved while it could not be found.
 */
class RetryTranscript
{
    /**
     * @return bool whether a fetch was queued
     *
     * @throws ValidationException when the item is not a video
     */
    public function handle(Item $item): bool
    {
        if ($item->kind !== ItemKind::Video) {
            throw ValidationException::withMessages(['transcript' => 'Only videos have transcripts.']);
        }

        if ($item->transcript_status !== TranscriptStatus::Unavailable) {
            return false;
        }

        $item->update(['transcript_status' => null, 'fetch_status' => FetchStatus::Pending]);
        FetchItemContent::dispatch($item);

        return true;
    }
}
