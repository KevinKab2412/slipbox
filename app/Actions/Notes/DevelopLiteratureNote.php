<?php

namespace App\Actions\Notes;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Starts a draft note from a Literature note, carrying its saved passages over as the draft's references.
 */
class DevelopLiteratureNote
{
    public function handle(User $user, Note $literature): Note
    {
        return DB::transaction(function () use ($user, $literature): Note {
            $atomic = $user->notes()->create([
                'type' => NoteType::Atomic,
                'body' => Note::Template,
                'item_id' => $literature->item_id,
                'origin_note_id' => $literature->id,
            ]);

            $references = $literature->references()->orderBy('id')->get([
                'highlight_id', 'item_id', 'quote', 'position', 'source_url', 'source_title',
            ]);
            $atomic->references()->createMany($references->map->getAttributes());

            return $atomic;
        });
    }
}
