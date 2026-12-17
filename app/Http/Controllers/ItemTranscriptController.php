<?php

namespace App\Http\Controllers;

use App\Actions\Items\RetryTranscript;
use App\Actions\Items\SaveTranscript;
use App\Http\Requests\UpdateTranscriptRequest;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ItemTranscriptController extends Controller
{
    /**
     * Try fetching a video's transcript again, for videos saved while it could not be found.
     */
    public function fetch(Item $item, RetryTranscript $retryTranscript): RedirectResponse
    {
        Gate::authorize('update', $item);

        $retryTranscript->handle($item);

        return back();
    }

    public function update(UpdateTranscriptRequest $request, Item $item, SaveTranscript $saveTranscript): RedirectResponse
    {
        Gate::authorize('update', $item);

        $saveTranscript->handle($item, $request->validated('transcript'));

        return back();
    }
}
