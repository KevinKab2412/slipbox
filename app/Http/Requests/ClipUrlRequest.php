<?php

namespace App\Http\Requests;

use App\Services\YouTube\YouTube;
use Illuminate\Foundation\Http\FormRequest;

class ClipUrlRequest extends FormRequest
{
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

        $url = YouTube::expandChannelShorthand(trim($input));

        if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) && str_contains($url, '.')) {
            $url = 'https://'.$url;
        }

        $this->merge(['url' => $url]);
    }
}
