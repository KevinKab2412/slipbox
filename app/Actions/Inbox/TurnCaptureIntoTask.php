<?php

namespace App\Actions\Inbox;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Turns a capture into an action on one of my projects, taking it out of the Inbox. Doing it twice for the
 * same project is harmless.
 */
class TurnCaptureIntoTask
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Note $capture): array
    {
        return [
            'project_id' => ['required', 'integer', Rule::exists('notes', 'id')
                ->where('user_id', $capture->user_id)->where('type', NoteType::Project->value)],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @throws ValidationException when the capture already belongs to another project's action
     */
    public function handle(Note $note, int $projectId, string $body): void
    {
        DB::transaction(function () use ($note, $projectId, $body): void {
            $project = Note::query()
                ->whereKey($projectId)
                ->where('user_id', $note->user_id)
                ->where('type', NoteType::Project)
                ->lockForUpdate()
                ->firstOrFail();
            $capture = Note::query()->where('type', NoteType::Fleeting)->lockForUpdate()->findOrFail($note->id);

            if ($capture->reviewed_at !== null) {
                if (ProjectAction::forProject($project)->where('capture_id', $capture->id)->exists()) {
                    return;
                }

                throw ValidationException::withMessages(['project_id' => 'This capture already belongs to a Project action.']);
            }

            ProjectAction::addToChecklist($project, $body, $capture);
            $capture->update(['reviewed_at' => now()]);
        });
    }
}
