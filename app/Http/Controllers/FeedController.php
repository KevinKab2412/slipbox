<?php

namespace App\Http\Controllers;

use App\Actions\Feeds\DeleteFeed;
use App\Actions\Feeds\RefreshAllFeeds;
use App\Actions\Feeds\RefreshFeedNow;
use App\Actions\SubscribeToFeed;
use App\Enums\ItemLocation;
use App\Http\Controllers\Concerns\RespondsToFeedSubscriptions;
use App\Http\Requests\StoreFeedRequest;
use App\Http\Resources\FeedResource;
use App\Http\Resources\ItemSummaryResource;
use App\Models\Feed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class FeedController extends Controller
{
    use RespondsToFeedSubscriptions;

    public function index(Request $request): Response
    {
        $feeds = $request->user()->feeds()->withCount('libraryItems')->orderBy('title')->get();

        return Inertia::render('feeds/Index', [
            'feeds' => FeedResource::collection($feeds),
        ]);
    }

    public function store(StoreFeedRequest $request, SubscribeToFeed $subscribe): RedirectResponse
    {
        return $this->subscribed($subscribe->handle($request->user(), $request->validated('url')));
    }

    public function show(Feed $feed): Response
    {
        Gate::authorize('view', $feed);

        $items = $feed->items()
            ->where('location', ItemLocation::Library)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->simplePaginate(50);

        return Inertia::render('feeds/Show', [
            'feed' => FeedResource::make($feed->loadCount('libraryItems')),
            'items' => ItemSummaryResource::collection($items),
        ]);
    }

    public function refresh(Feed $feed, RefreshFeedNow $refreshFeed): RedirectResponse
    {
        Gate::authorize('update', $feed);

        $refreshFeed->handle($feed);

        Inertia::flash('toast', $feed->last_error !== null
            ? ['type' => 'error', 'message' => 'Refresh failed: '.$feed->last_error]
            : ['type' => 'success', 'message' => 'Feed refreshed.']);

        return back();
    }

    public function refreshAll(Request $request, RefreshAllFeeds $refreshAll): RedirectResponse
    {
        ['refreshed' => $refreshed, 'failed' => $failed] = $refreshAll->handle($request->user());

        if ($refreshed + $failed === 0) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'No feeds to refresh.']);
        } else {
            $message = 'Refreshed '.$refreshed.' '.Str::plural('feed', $refreshed).'.';

            if ($failed > 0) {
                $message .= ' '.$failed.' '.Str::plural('feed', $failed).' failed.';
            }

            Inertia::flash('toast', [
                'type' => $failed === 0 ? 'success' : ($refreshed === 0 ? 'error' : 'warning'),
                'message' => $message,
            ]);
        }

        return to_route('feeds.index');
    }

    /**
     * Unsubscribe and delete every post the feed brought in, archived ones included, with their highlights.
     * They are removed for good so that subscribing again brings them back instead of skipping them as deleted.
     */
    public function destroy(Feed $feed, DeleteFeed $deleteFeed): RedirectResponse
    {
        Gate::authorize('delete', $feed);

        $deleted = $deleteFeed->handle($feed);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unsubscribed from '.$feed->title.' and deleted its '.$deleted.' '.Str::plural('post', $deleted).'.']);

        return to_route('feeds.index');
    }
}
