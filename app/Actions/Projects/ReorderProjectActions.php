<?php

namespace App\Actions\Projects;

use App\Models\Note;
use App\Models\ProjectAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts a project's checklist in a new order. The order must list every action exactly once.
 */
class ReorderProjectActions
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'action_ids' => ['present', 'array', 'list'],
            'action_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * @param  list<int>  $order
     *
     * @throws ValidationException when the order does not match the checklist
     */
    public function handle(Note $project, array $order): void
    {
        DB::transaction(function () use ($project, $order): void {
            $lockedProject = Note::query()->lockForUpdate()->findOrFail($project->id);
            $actions = ProjectAction::forProject($lockedProject)->get()->keyBy('id');

            if (count($order) !== $actions->count() || array_diff($order, $actions->keys()->all()) !== []) {
                throw ValidationException::withMessages(['action_ids' => 'The checklist changed. Try reordering again.']);
            }

            foreach ($order as $position => $id) {
                $actions->get($id)?->update(['position' => $position + 1]);
            }
        });
    }
}
