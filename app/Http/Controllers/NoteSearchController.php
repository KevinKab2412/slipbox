<?php

namespace App\Http\Controllers;

use App\Actions\Notes\SearchNotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Finds notes, sources and captures by the words in them, for the switcher and the Connect dialog.
 */
class NoteSearchController extends Controller
{
    public function __invoke(Request $request, SearchNotes $search): JsonResponse
    {
        return response()->json(['results' => $search->handle($request->user(), $request->validate(SearchNotes::rules()))]);
    }
}
