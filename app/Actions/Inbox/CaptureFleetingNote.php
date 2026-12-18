<?php

namespace App\Actions\Inbox;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\User;

/**
 * Keeps a quick thought in the Inbox, optionally about something I was reading.
 */
class CaptureFleetingNote
{
    public function handle(User $user, string $body, ?int $itemId = null): Note
    {
        return $user->notes()->create([
            'type' => NoteType::Fleeting,
            'body' => trim($body),
            'item_id' => $itemId,
        ]);
    }
}
