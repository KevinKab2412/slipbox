<?php

namespace App\Mcp\Tools;

use App\Actions\Projects\DeleteProject;
use App\Actions\Projects\DeleteProjectAction;
use App\Actions\Projects\RemoveProjectMaterial;
use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectAction;
use App\Models\ProjectMaterial;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('project_delete')]
#[Description('Remove from projects for good. action=delete deletes a project with its checklist and materials list (captures that became its actions go back to the Inbox; the gathered notes and sources stay). action=delete_action removes one checklist action (a capture it came from goes back to the Inbox). action=remove_material takes a note or source out of the project\'s materials (the note or source stays). Requires confirm=true; without it nothing changes and the reply says what would be removed.')]
#[IsDestructive]
#[IsOpenWorld(false)]
class ProjectDeleteTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $action = $this->action($request, ['delete', 'delete_action', 'remove_material']);

        return match ($action) {
            'delete' => $this->delete($request, $user),
            'delete_action' => $this->deleteAction($request, $user),
            default => $this->removeMaterial($request, $user),
        };
    }

    private function delete(Request $request, User $user): Response|ResponseFactory
    {
        $project = $this->note($user, 'delete', $this->id($request), NoteType::Project, 'project');

        if (! $this->confirmed($request)) {
            $actions = ProjectAction::forProject($project)->count();
            $captures = ProjectAction::forProject($project)->whereNotNull('capture_id')->count();
            $materials = ProjectMaterial::forProject($project)->count();

            return $this->needsConfirmation('permanently delete project '.$project->id.' "'.$project->title.'" with its '
                .$actions.' '.Str::plural('action', $actions).' and '.$materials.' '.Str::plural('material', $materials).' listed; '
                .$captures.' '.Str::plural('capture', $captures).' would go back to the Inbox. This cannot be undone.');
        }

        app(DeleteProject::class)->handle($project);

        return Response::structured(['deleted' => true, 'id' => $project->id]);
    }

    private function deleteAction(Request $request, User $user): Response|ResponseFactory
    {
        $project = $this->project($request, $user);
        $id = $this->id($request, 'action_id');
        $action = ProjectAction::forProject($project)->find($id);

        if ($action === null) {
            throw $this->notFound('project action', $id);
        }

        if (! $this->confirmed($request)) {
            return $this->needsConfirmation('remove the action "'.Str::limit($action->body, 80).'" from project '.$project->id
                .($action->capture_id !== null ? '; the capture it came from goes back to the Inbox.' : '.'));
        }

        app(DeleteProjectAction::class)->handle($project, $action);

        return Response::structured(['deleted' => true, 'project_id' => $project->id, 'action_id' => $id]);
    }

    private function removeMaterial(Request $request, User $user): Response|ResponseFactory
    {
        $project = $this->project($request, $user);
        $id = $this->id($request, 'material_id');
        $material = ProjectMaterial::forProject($project)->find($id);

        if ($material === null) {
            throw $this->notFound('project material', $id);
        }

        if (! $this->confirmed($request)) {
            return $this->needsConfirmation('take material '.$id.' out of project '.$project->id.'. The note or source itself stays.');
        }

        app(RemoveProjectMaterial::class)->handle($material);

        return Response::structured(['removed' => true, 'project_id' => $project->id, 'material_id' => $id]);
    }

    private function project(Request $request, User $user): Note
    {
        return $this->note($user, 'update', $this->id($request), NoteType::Project, 'project');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['delete', 'delete_action', 'remove_material'])->required(),
            'id' => $schema->integer()->required()->description('The project.'),
            'action_id' => $schema->integer()->description('For delete_action: the checklist action.'),
            'material_id' => $schema->integer()->description('For remove_material: the material, from project_read show.'),
            'confirm' => $this->confirmSchema($schema),
        ];
    }
}
