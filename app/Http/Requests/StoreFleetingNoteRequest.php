<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFleetingNoteRequest extends FormRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return self::rulesFor($this->user());
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public static function rulesFor(?User $user): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where('user_id', $user?->id)],
        ];
    }
}
