<?php

namespace App\Actions\Projects;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectAction;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a project for good, with its actions and materials. Captures that became its actions go back to
 * the Inbox; the notes and sources it gathered stay.
 */
class DeleteProject
{
    public function handle(Note $project): void
    {
        DB::transaction(function () use ($project): void {
            $lockedProject = Note::query()->lockForUpdate()->findOrFail($project->id);

            Note::query()->whereIn('id', ProjectAction::forProject($lockedProject)->select('capture_id'))
                ->where('type', NoteType::Fleeting)
                ->update(['reviewed_at' => null]);

            $lockedProject->delete();
        });
    }
}
