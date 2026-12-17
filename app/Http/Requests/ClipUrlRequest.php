<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesUrlInput;
use Illuminate\Foundation\Http\FormRequest;

class ClipUrlRequest extends FormRequest
{
    use NormalizesUrlInput;

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'title' => ['nullable', 'string', 'max:1000'],
            'from_bookmarklet' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'url.url' => 'Enter a full web address starting with http:// or https://.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $input = $this->input('url');

        if (! is_string($input)) {
            return;
        }

        $this->merge(['url' => self::normalizeUrl($input)]);
    }
}
