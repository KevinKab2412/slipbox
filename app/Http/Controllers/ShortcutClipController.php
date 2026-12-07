<?php

namespace App\Http\Controllers;

use App\Actions\ClipUrl;
use App\Http\Requests\ClipUrlRequest;
use Illuminate\Http\JsonResponse;

class ShortcutClipController extends Controller
{
    public function __invoke(ClipUrlRequest $request, ClipUrl $clipUrl): JsonResponse
    {
        $clipUrl->handle($request->user(), $request->validated('url'), $request->validated('title'));

        return response()->json(['message' => 'Saved to Slipbox.']);
    }
}
