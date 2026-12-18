<?php

namespace App\Actions\Inbox;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The captures waiting in the Inbox, oldest first, split into those to review now and those set aside for later.
 */
class ListInbox
{
    /**
     * @return array{now: Collection<int, Note>, later: Collection<int, Note>}
     */
    public function handle(User $user): array
    {
        [$now, $later] = $user->notes()
            ->where('type', NoteType::Fleeting)
            ->whereNull('reviewed_at')
            ->with('item')
            ->oldest()
            ->oldest('id')
            ->get()
            ->partition(fn (Note $note): bool => $note->later_at === null);

        return ['now' => $now->values(), 'later' => $later->values()];
    }
}
