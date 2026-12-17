<?php

namespace App\Actions\Projects;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectAction;
use Illuminate\Support\Facades\DB;

/**
 * Removes an action from a project's checklist. A capture it came from goes back to the Inbox.
 */
class DeleteProjectAction
{
    public function handle(Note $project, ProjectAction $action): void
    {
        DB::transaction(function () use ($project, $action): void {
            $lockedProject = Note::query()->lockForUpdate()->findOrFail($project->id);
            $lockedAction = ProjectAction::forProject($lockedProject)->findOrFail($action->id);

            if ($lockedAction->capture_id !== null) {
                $lockedAction->capture()->where('type', NoteType::Fleeting)->update(['reviewed_at' => null]);
            }

            $lockedAction->delete();
        });
    }
}
