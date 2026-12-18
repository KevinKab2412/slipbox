<?php

namespace App\Http\Controllers;

use App\Actions\Projects\AddProjectMaterial;
use App\Actions\Projects\RemoveProjectMaterial;
use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectMaterial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectMaterialController extends Controller
{
    public function store(Request $request, Note $project, AddProjectMaterial $addMaterial): RedirectResponse
    {
        Gate::authorize('update', $project);
        abort_unless($project->type === NoteType::Project, 404);

        $addMaterial->handle($project, $request->validate(AddProjectMaterial::rules($project)));

        return back();
    }

    public function destroy(Note $project, ProjectMaterial $material, RemoveProjectMaterial $removeMaterial): RedirectResponse
    {
        Gate::authorize('update', $project);
        abort_unless($project->type === NoteType::Project && $material->project_id === $project->id, 404);

        $removeMaterial->handle($material);

        return back();
    }
}
