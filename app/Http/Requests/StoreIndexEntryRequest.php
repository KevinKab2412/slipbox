<?php

namespace App\Http\Requests;

use App\Enums\NoteType;
use App\Models\IndexEntry;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIndexEntryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['keyword' => self::normalizeKeyword($this->input('keyword'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::rulesFor($this->user(), $this->input('keyword'));
    }

    public static function normalizeKeyword(mixed $keyword): string
    {
        return trim(is_scalar($keyword) ? (string) $keyword : '');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function rulesFor(?User $user, mixed $keyword): array
    {
        $userId = $user?->id;

        return [
            'keyword' => [
                'required',
                'string',
                'max:60',
                function (string $attribute, mixed $value, Closure $fail) use ($userId): void {
                    $count = IndexEntry::query()->where('user_id', $userId)->where('keyword', $value)->count();

                    if ($count >= IndexEntry::MaxNotesPerKeyword) {
                        $fail('A keyword points at three notes at most. Pick the best ways in.');
                    }
                },
            ],
            'note_id' => [
                'required',
                'integer',
                Rule::exists('notes', 'id')->where('user_id', $userId)->where('type', NoteType::Atomic->value),
                Rule::unique('index_entries', 'note_id')->where('user_id', $userId)->where('keyword', $keyword),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'keyword.required' => 'Name the keyword you would search for later.',
            'note_id.required' => 'Choose the note this keyword leads to.',
            'note_id.unique' => 'That note is already under this keyword.',
        ];
    }
}
