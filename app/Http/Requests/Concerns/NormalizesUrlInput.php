<?php

namespace App\Http\Requests\Concerns;

use App\Services\YouTube\YouTube;

trait NormalizesUrlInput
{
    /**
     * Expand a YouTube channel shorthand and add https:// to a bare address like "example.com/post".
     */
    public static function normalizeUrl(string $input): string
    {
        $url = YouTube::expandChannelShorthand(trim($input));

        if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) && str_contains($url, '.')) {
            $url = 'https://'.$url;
        }

        return $url;
    }
}
