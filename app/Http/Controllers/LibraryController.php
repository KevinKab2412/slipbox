<?php

namespace App\Http\Controllers;

use App\Actions\Feeds\QueueStaleFeedRefreshes;
use App\Actions\Library\ListLibraryItems;
use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Http\Resources\ItemSummaryResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One stream of everything saved and every followed feed's posts, newest arrivals first, plus the archive.
 * Opening it refreshes stale feeds in the background.
 */
class LibraryController extends Controller
{
    public function __invoke(Request $request, ListLibraryItems $library, QueueStaleFeedRefreshes $refreshStaleFeeds): Response
    {
        $user = $request->user();
        $location = ItemLocation::tryFrom($request->string('location')->toString()) ?? ItemLocation::Library;
        $kind = ItemKind::tryFrom($request->string('kind')->toString());

        $refreshStaleFeeds->handle($user);

        $items = $library->query($user, $location, $kind)
            ->simplePaginate(30)
            ->withQueryString();

        return Inertia::render('library/Index', [
            'items' => ItemSummaryResource::collection($items),
            'location' => $location,
            'kind' => $kind,
            'counts' => $library->counts($user, $kind),
        ]);
    }
}
