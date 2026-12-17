<?php

namespace App\Mcp\Tools;

use App\Actions\Projects\DescribeProject;
use App\Enums\NoteType;
use App\Models\ProjectMaterial;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('project_read')]
#[Description('Read projects. action=list returns every project (title, outcome, start and due dates, state planning/active/done), most recently edited first. action=show returns one project with its checklist of actions in order (with the Inbox capture each came from) and the notes and sources gathered as its materials.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ProjectReadTool extends SlipboxTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $describe = app(DescribeProject::class);

        if ($this->action($request, ['list', 'show']) === 'list') {
            return Response::structured([
                'projects' => $user->notes()
                    ->where('type', NoteType::Project)
                    ->latest('updated_at')
                    ->latest('id')
                    ->get()
                    ->map($describe->details(...))
                    ->all(),
            ]);
        }

        $project = $this->note($user, 'view', $this->id($request), NoteType::Project, 'project');
        $sources = ProjectMaterial::forProject($project)->get(['id', 'note_id', 'item_id'])->keyBy('id');

        return Response::structured([
            'project' => $describe->details($project),
            'actions' => $describe->actions($project),
            'materials' => array_map(fn (array $material): array => [
                ...$material,
                'note_id' => $sources->get($material['id'])?->note_id,
                'item_id' => $sources->get($material['id'])?->item_id,
            ], $describe->materials($project)),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'show'])->required(),
            'id' => $schema->integer()->description('The project, for show.'),
        ];
    }
}
