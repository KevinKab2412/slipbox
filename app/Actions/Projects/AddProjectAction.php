<?php

namespace App\Actions\Projects;

use App\Models\Note;
use App\Models\ProjectAction;
use Illuminate\Support\Facades\DB;

/**
 * Adds an action to the end of a project's checklist.
 */
class AddProjectAction
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return ['body' => ['required', 'string', 'max:5000']];
    }

    public function handle(Note $project, string $body): ProjectAction
    {
        return DB::transaction(function () use ($project, $body): ProjectAction {
            $lockedProject = Note::query()->lockForUpdate()->findOrFail($project->id);

            return ProjectAction::addToChecklist($lockedProject, $body);
        });
    }
}
