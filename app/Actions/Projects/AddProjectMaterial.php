<?php

namespace App\Actions\Projects;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectMaterial;
use Illuminate\Validation\Rule;

/**
 * Gathers a note, Literature note, other project or source into a project's materials. Adding one twice keeps one.
 */
class AddProjectMaterial
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Note $project): array
    {
        return [
            'note_id' => ['required_without:item_id', 'prohibits:item_id', 'nullable', 'integer', Rule::notIn([$project->id]),
                Rule::exists('notes', 'id')->where('user_id', $project->user_id)->whereIn('type', [
                    NoteType::Atomic->value, NoteType::Literature->value, NoteType::Project->value,
                ]),
            ],
            'item_id' => ['required_without:note_id', 'nullable', 'integer', Rule::exists('items', 'id')->where('user_id', $project->user_id)->withoutTrashed()],
        ];
    }

    /**
     * @param  array{note_id?: int|string|null, item_id?: int|string|null}  $validated  validated by rules()
     */
    public function handle(Note $project, array $validated): ProjectMaterial
    {
        return ProjectMaterial::query()->firstOrCreate([
            'project_id' => $project->id,
            'note_id' => $validated['note_id'] ?? null,
            'item_id' => $validated['item_id'] ?? null,
        ]);
    }
}
