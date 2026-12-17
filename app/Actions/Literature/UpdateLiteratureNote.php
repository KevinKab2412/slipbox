<?php

namespace App\Actions\Literature;

use App\Models\Note;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Edits a Literature note's title and summary, and what I made of one of its saved passages.
 */
class UpdateLiteratureNote
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'reference' => ['sometimes', 'required', 'array:id,point,context,response'],
            'reference.id' => ['required_with:reference', 'integer'],
            'reference.point' => ['nullable', 'string', 'max:20000'],
            'reference.context' => ['nullable', 'string', 'max:20000'],
            'reference.response' => ['nullable', 'string', 'max:20000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated  validated by rules()
     */
    public function handle(Note $note, array $validated): void
    {
        DB::transaction(function () use ($validated, $note): void {
            if (isset($validated['reference'])) {
                $reference = $note->references()->whereKey($validated['reference']['id'])->firstOrFail();
                $reference->update(Arr::only($validated['reference'], ['point', 'context', 'response']));
            }

            $note->update(Arr::only($validated, ['title', 'body']));
        });
    }
}
