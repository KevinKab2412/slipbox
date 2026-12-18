<?php

namespace App\Actions\Projects;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Starts a project in planning, with a first action to define the next concrete step.
 */
class CreateProject
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return ['title' => ['required', 'string', 'max:200']];
    }

    public function handle(User $user, string $title): Note
    {
        return DB::transaction(function () use ($user, $title): Note {
            $project = $user->notes()->create([
                'type' => NoteType::Project,
                'title' => $title,
                'project_state' => 'planning',
            ]);

            ProjectAction::addToChecklist($project, 'Define the next concrete action');

            return $project;
        });
    }
}
