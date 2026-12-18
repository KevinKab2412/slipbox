<?php

namespace App\Actions\Notes;

use App\Actions\LinkNotes;
use App\Enums\NoteRelation;
use App\Enums\NoteType;
use App\Models\Note;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Starts a draft note, optionally titled, or continuing the line of thought after another note.
 */
class CreateNote
{
    public function __construct(private LinkNotes $linkNotes) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(User $user): array
    {
        return [
            'title' => ['nullable', 'string', 'max:200'],
            'after' => ['nullable', 'integer', Rule::exists('notes', 'id')->where('user_id', $user->id)->where('type', NoteType::Atomic->value)],
        ];
    }

    /**
     * @param  array{title?: string|null, after?: int|string|null}  $validated  validated by rules()
     */
    public function handle(User $user, array $validated): Note
    {
        $note = $user->notes()->create([
            'type' => NoteType::Atomic,
            'title' => filled($validated['title'] ?? null) ? trim($validated['title']) : null,
            'body' => Note::Template,
        ]);

        if (isset($validated['after'])) {
            $this->linkNotes->handle($note, $user->notes()->findOrFail((int) $validated['after']), NoteRelation::Next, null);
        }

        return $note;
    }
}
