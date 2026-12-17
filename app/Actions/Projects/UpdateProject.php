<?php

namespace App\Actions\Projects;

use App\Models\Note;
use Illuminate\Validation\Rule;

/**
 * Edits a project's title, outcome, dates and state.
 */
class UpdateProject
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'project_state' => ['sometimes', 'required', Rule::in(['planning', 'active', 'done'])],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated  validated by rules()
     */
    public function handle(Note $project, array $validated): void
    {
        $project->update($validated);
    }
}
