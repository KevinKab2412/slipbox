<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesUrlInput;
use Illuminate\Foundation\Http\FormRequest;

class StoreFeedRequest extends FormRequest
{
    use NormalizesUrlInput;

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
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
        $this->merge(['url' => self::normalizeUrl((string) $this->input('url'))]);
    }
}
