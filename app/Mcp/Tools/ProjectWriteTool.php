<?php

namespace App\Mcp\Tools;

use App\Actions\Projects\AddProjectAction;
use App\Actions\Projects\AddProjectMaterial;
use App\Actions\Projects\CreateProject;
use App\Actions\Projects\DescribeProject;
use App\Actions\Projects\ReorderProjectActions;
use App\Actions\Projects\UpdateProject;
use App\Actions\Projects\UpdateProjectAction;
use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectAction;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('project_write')]
#[Description('Plan projects. action=create starts a project in planning with a first action. action=update changes a project\'s title, outcome (body), start_date, due_date (YYYY-MM-DD, null clears) or project_state (planning, active, done). action=add_action appends an action to the checklist; action=update_action rewords it (body) and/or ticks it off (done). action=reorder_actions puts the checklist in a new order (action_ids lists every action once). action=add_material gathers a note, Literature note, other project (note_id) or library item (item_id) into the project.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProjectWriteTool extends SlipboxTool
{
    private const array Actions = ['create', 'update', 'add_action', 'update_action', 'reorder_actions', 'add_material'];

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $action = $this->action($request, self::Actions);

        if ($action === 'create') {
            $validated = $request->validate(CreateProject::rules());

            return $this->describe(app(CreateProject::class)->handle($user, $validated['title']));
        }

        $project = $this->note($user, 'update', $this->id($request), NoteType::Project, 'project');

        match ($action) {
            'update' => $this->update($request, $project),
            'add_action' => app(AddProjectAction::class)->handle($project, $request->validate(AddProjectAction::rules())['body']),
            'update_action' => $this->updateAction($request, $project),
            'reorder_actions' => app(ReorderProjectActions::class)->handle(
                $project,
                array_values(array_map(intval(...), $request->validate(ReorderProjectActions::rules())['action_ids'])),
            ),
            default => app(AddProjectMaterial::class)->handle($project, $request->validate(AddProjectMaterial::rules($project))),
        };

        return $this->describe($project->refresh());
    }

    private function update(Request $request, Note $project): void
    {
        $validated = $request->validate(UpdateProject::rules());

        if ($validated !== []) {
            app(UpdateProject::class)->handle($project, $validated);
        }
    }

    private function updateAction(Request $request, Note $project): void
    {
        $id = $this->id($request, 'action_id');
        $action = ProjectAction::forProject($project)->find($id);

        if ($action === null) {
            throw $this->notFound('project action', $id);
        }

        app(UpdateProjectAction::class)->handle($action, $request->validate(UpdateProjectAction::rules()));
    }

    private function describe(Note $project): ResponseFactory
    {
        $describe = app(DescribeProject::class);

        return Response::structured([
            'project' => $describe->details($project),
            'actions' => $describe->actions($project),
            'materials' => $describe->materials($project),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(self::Actions)->required(),
            'id' => $schema->integer()->description('The project, for every action but create.'),
            'title' => $schema->string()->max(200)->description('For create and update: the project\'s title.'),
            'body' => $schema->string()->max(20000)->nullable()->description('For update: the outcome. For add_action and update_action: the action\'s wording (5000 characters at most).'),
            'start_date' => $schema->string()->nullable()->description('For update: YYYY-MM-DD, or null.'),
            'due_date' => $schema->string()->nullable()->description('For update: YYYY-MM-DD, or null.'),
            'project_state' => $schema->string()->enum(['planning', 'active', 'done'])->description('For update.'),
            'action_id' => $schema->integer()->description('For update_action: the checklist action.'),
            'done' => $schema->boolean()->description('For update_action: tick off (true) or reopen (false).'),
            'action_ids' => $schema->array()->items($schema->integer())->description('For reorder_actions: every action id in the new order.'),
            'note_id' => $schema->integer()->description('For add_material: a note, Literature note or other project.'),
            'item_id' => $schema->integer()->description('For add_material: a library item, instead of note_id.'),
        ];
    }
}
