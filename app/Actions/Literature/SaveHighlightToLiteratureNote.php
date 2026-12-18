<?php

namespace App\Actions\Literature;

use App\Enums\NoteType;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Saves a highlight to a Literature note about its source: a new note, or one already written about it.
 * Saving the same highlight to the same note twice keeps one passage.
 */
class SaveHighlightToLiteratureNote
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(User $user, Item $item): array
    {
        return [
            'note_id' => [
                'nullable',
                'integer',
                Rule::exists('notes', 'id')
                    ->where('user_id', $user->id)
                    ->where('type', NoteType::Literature->value)
                    ->where('item_id', $item->id),
            ],
            'title' => ['required_without:note_id', 'nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:20000'],
            'point' => ['nullable', 'string', 'max:20000'],
            'context' => ['nullable', 'string', 'max:20000'],
            'response' => ['nullable', 'string', 'max:20000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated  validated by rules()
     */
    public function handle(User $user, Highlight $highlight, Item $item, array $validated): Note
    {
        return DB::transaction(function () use ($user, $highlight, $item, $validated): Note {
            $note = isset($validated['note_id'])
                ? $user->notes()
                    ->where('type', NoteType::Literature)
                    ->where('item_id', $item->id)
                    ->lockForUpdate()
                    ->whereKey($validated['note_id'])
                    ->firstOrFail()
                : $user->notes()->create([
                    'type' => NoteType::Literature,
                    'item_id' => $item->id,
                    ...Arr::only($validated, ['title', 'body']),
                ]);

            $note->references()->firstOrCreate(['highlight_id' => $highlight->id], [
                'item_id' => $item->id,
                'quote' => $highlight->quote,
                'position' => $highlight->position,
                'source_title' => $item->title,
                'source_url' => $item->url,
                ...Arr::only($validated, ['point', 'context', 'response']),
            ]);

            return $note;
        });
    }
}
