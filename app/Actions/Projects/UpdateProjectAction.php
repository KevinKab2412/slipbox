<?php

namespace App\Actions\Projects;

use App\Models\ProjectAction;
use Illuminate\Support\Carbon;

/**
 * Edits a project action's wording, and ticks it off or reopens it. Ticking off keeps the first time it was done.
 */
class UpdateProjectAction
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'body' => ['sometimes', 'required', 'string', 'max:5000'],
            'done' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * @param  array{body?: string, done?: bool|int|string}  $validated  validated by rules()
     */
    public function handle(ProjectAction $action, array $validated): void
    {
        if (array_key_exists('body', $validated)) {
            $action->body = $validated['body'];
        }

        if (array_key_exists('done', $validated)) {
            $action->completed_at = filter_var($validated['done'], FILTER_VALIDATE_BOOLEAN) ? ($action->completed_at ?? Carbon::now()) : null;
        }

        $action->save();
    }
}
