<?php

namespace App\Http\Controllers;

use App\Actions\Projects\CreateProject;
use App\Actions\Projects\DeleteProject;
use App\Actions\Projects\DescribeProject;
use App\Actions\Projects\UpdateProject;
use App\Enums\NoteType;
use App\Models\Note;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function index(Request $request, DescribeProject $describe): Response
    {
        return Inertia::render('projects/Index', [
            'projects' => $request->user()->notes()
                ->where('type', NoteType::Project)
                ->latest('updated_at')
                ->latest('id')
                ->get()
                ->map($describe->details(...)),
        ]);
    }

    public function store(Request $request, CreateProject $createProject): RedirectResponse
    {
        $validated = $request->validate(CreateProject::rules());

        $project = $createProject->handle($request->user(), $validated['title']);

        return to_route('projects.show', $project);
    }

    public function show(Note $project, DescribeProject $describe): Response
    {
        Gate::authorize('view', $project);
        abort_unless($project->type === NoteType::Project, 404);

        return Inertia::render('projects/Show', [
            'project' => $describe->details($project),
            'actions' => $describe->actions($project),
            'materials' => $describe->materials($project),
        ]);
    }

    public function update(Request $request, Note $project, UpdateProject $updateProject): RedirectResponse
    {
        Gate::authorize('update', $project);
        abort_unless($project->type === NoteType::Project, 404);

        $updateProject->handle($project, $request->validate(UpdateProject::rules()));

        return back();
    }

    public function destroy(Note $project, DeleteProject $deleteProject): RedirectResponse
    {
        Gate::authorize('delete', $project);
        abort_unless($project->type === NoteType::Project, 404);

        $deleteProject->handle($project);

        return to_route('projects.index');
    }
}
