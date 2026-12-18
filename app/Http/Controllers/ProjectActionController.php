<?php

namespace App\Http\Controllers;

use App\Actions\Projects\AddProjectAction;
use App\Actions\Projects\DeleteProjectAction;
use App\Actions\Projects\ReorderProjectActions;
use App\Actions\Projects\UpdateProjectAction;
use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectActionController extends Controller
{
    public function store(Request $request, Note $project, AddProjectAction $addAction): RedirectResponse
    {
        $this->authorizeProject($project);

        $validated = $request->validate(AddProjectAction::rules());

        $addAction->handle($project, $validated['body']);

        return back();
    }

    public function update(Request $request, Note $project, ProjectAction $action, UpdateProjectAction $updateAction): RedirectResponse
    {
        $this->authorizeProject($project);
        abort_unless($action->project_id === $project->id, 404);

        $updateAction->handle($action, $request->validate(UpdateProjectAction::rules()));

        return back();
    }

    public function destroy(Note $project, ProjectAction $action, DeleteProjectAction $deleteAction): RedirectResponse
    {
        $this->authorizeProject($project);
        abort_unless($action->project_id === $project->id, 404);

        $deleteAction->handle($project, $action);

        return back();
    }

    public function reorder(Request $request, Note $project, ReorderProjectActions $reorder): RedirectResponse
    {
        $this->authorizeProject($project);

        $validated = $request->validate(ReorderProjectActions::rules());

        $reorder->handle($project, array_values(array_map(intval(...), $validated['action_ids'])));

        return back();
    }

    private function authorizeProject(Note $project): void
    {
        Gate::authorize('update', $project);

        abort_unless($project->type === NoteType::Project, 404);
    }
}
