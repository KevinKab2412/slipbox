<?php

use App\Enums\FetchStatus;
use App\Enums\ItemLocation;
use App\Enums\TranscriptStatus;
use App\Jobs\FetchItemContent;
use App\Jobs\RefreshFeed;
use App\Mcp\Servers\SlipboxServer;
use App\Mcp\Tools\FeedDeleteTool;
use App\Mcp\Tools\FeedItemsArchiveTool;
use App\Mcp\Tools\FeedItemsDeleteTool;
use App\Mcp\Tools\FeedReadTool;
use App\Mcp\Tools\FeedWriteTool;
use App\Mcp\Tools\HighlightDeleteTool;
use App\Mcp\Tools\HighlightWriteTool;
use App\Mcp\Tools\ItemDeleteTool;
use App\Mcp\Tools\ItemReadTool;
use App\Mcp\Tools\ItemWriteTool;
use App\Models\Feed;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
});

describe('item_read', function () {
    it('lists the library newest first with counts, without fetching anything', function () {
        $user = mcpUser();
        $older = Item::factory()->for($user)->create(['location_changed_at' => now()->subDay()]);
        $newer = Item::factory()->for($user)->create(['location_changed_at' => now()]);
        Item::factory()->for($user)->location(ItemLocation::Archive)->create();
        Item::factory()->create();
        Feed::factory()->for($user)->create(['last_fetched_at' => null]);

        SlipboxServer::actingAs($user)->tool(ItemReadTool::class, ['action' => 'list'])
            ->assertOk()
            ->assertStructuredContentPath('items.0.id', $newer->id)
            ->assertStructuredContentPath('items.1.id', $older->id)
            ->assertStructuredContentCount(2, 'items')
            ->assertStructuredContentPath('counts.archive', 1)
            ->assertStructuredContentPath('has_more', false);

        Queue::assertNothingPushed();
    });

    it('shows an item with its highlights but does not queue its missing content', function () {
        $user = mcpUser();
        $item = Item::factory()->for($user)->create(['has_full_content' => false, 'fetch_error' => null]);
        Highlight::factory()->for($item)->create(['quote' => 'A passage']);
        expect($item->needsFetch())->toBeTrue();

        SlipboxServer::actingAs($user)->tool(ItemReadTool::class, ['action' => 'show', 'id' => $item->id])
            ->assertOk()
            ->assertStructuredContentPath('item.id', $item->id)
            ->assertStructuredContentPath('highlights.0.quote', 'A passage')
            ->assertStructuredContentMissingPath('item.content_html');

        Queue::assertNothingPushed();
        expect($item->fresh()->fetch_status)->toBe(FetchStatus::Ready);
    });

    it('treats another user\'s item as not found', function () {
        SlipboxServer::actingAs(mcpUser())->tool(ItemReadTool::class, ['action' => 'show', 'id' => Item::factory()->create()->id])
            ->assertHasErrors(['not found']);
    });
});

describe('item_write', function () {
    it('clips a URL and queues fetching it', function () {
        $user = mcpUser();

        SlipboxServer::actingAs($user)->tool(ItemWriteTool::class, ['action' => 'clip', 'url' => 'example.com/essay', 'title' => 'An essay'])
            ->assertOk()
            ->assertStructuredContentPath('saved_as', 'item')
            ->assertStructuredContentPath('item.url', 'https://example.com/essay');

        expect($user->items()->sole()->title)->toBe('An essay');
        Queue::assertPushed(FetchItemContent::class);
    });

    it('refuses a URL the web form refuses', function () {
        SlipboxServer::actingAs(mcpUser())->tool(ItemWriteTool::class, ['action' => 'clip', 'url' => 'not a url'])
            ->assertHasErrors(['Enter a full web address']);

        expect(Item::query()->count())->toBe(0);
    });

    it('archives an item and edits its note and overview', function () {
        $user = mcpUser();
        $item = Item::factory()->for($user)->create(['source_overview' => ['capture' => 'Kept', 'questions' => 'Old']]);

        SlipboxServer::actingAs($user)->tool(ItemWriteTool::class, [
            'action' => 'update', 'id' => $item->id, 'location' => 'archive', 'note' => 'Worth rereading', 'source_overview' => ['questions' => 'New'],
        ])->assertOk()->assertStructuredContentPath('item.location', 'archive');

        expect($item->fresh())
            ->location->toBe(ItemLocation::Archive)
            ->note->toBe('Worth rereading')
            ->source_overview->toBe(['capture' => 'Kept', 'questions' => 'New']);
    });

    it('refuses to change another user\'s item', function () {
        $item = Item::factory()->create();

        SlipboxServer::actingAs(mcpUser())->tool(ItemWriteTool::class, ['action' => 'update', 'id' => $item->id, 'location' => 'archive'])
            ->assertHasErrors(['not found']);

        expect($item->fresh()->location)->toBe(ItemLocation::Library);
    });

    it('refetches content only when it is needed', function () {
        $user = mcpUser();
        $needsFetch = Item::factory()->for($user)->create(['has_full_content' => false]);
        $complete = Item::factory()->for($user)->create();

        SlipboxServer::actingAs($user)->tool(ItemWriteTool::class, ['action' => 'refetch', 'id' => $complete->id])
            ->assertOk()->assertStructuredContentPath('queued', false);
        Queue::assertNothingPushed();

        SlipboxServer::actingAs($user)->tool(ItemWriteTool::class, ['action' => 'refetch', 'id' => $needsFetch->id])
            ->assertOk()->assertStructuredContentPath('queued', true);
        Queue::assertPushed(FetchItemContent::class, fn (FetchItemContent $job): bool => $job->item->is($needsFetch));
    });

    it('saves a pasted transcript and retries a missing one, for videos only', function () {
        $user = mcpUser();
        $video = Item::factory()->for($user)->video()->create();
        $article = Item::factory()->for($user)->create();

        SlipboxServer::actingAs($user)->tool(ItemWriteTool::class, ['action' => 'retry_transcript', 'id' => $video->id])
            ->assertOk()->assertStructuredContentPath('queued', true);
        Queue::assertPushed(FetchItemContent::class);

        SlipboxServer::actingAs($user)->tool(ItemWriteTool::class, ['action' => 'save_transcript', 'id' => $video->id, 'transcript' => "First line.\n\nSecond paragraph."])
            ->assertOk()->assertStructuredContentPath('transcript_status', 'pasted');
        expect($video->fresh()->transcript_status)->toBe(TranscriptStatus::Pasted);

        SlipboxServer::actingAs($user)->tool(ItemWriteTool::class, ['action' => 'save_transcript', 'id' => $article->id, 'transcript' => 'Text'])
            ->assertHasErrors(['Only videos have transcripts.']);
    });
});

describe('item_delete', function () {
    it('needs confirm=true, then moves the item to the trash', function () {
        $user = mcpUser();
        $item = Item::factory()->for($user)->create(['title' => 'Long read']);

        SlipboxServer::actingAs($user)->tool(ItemDeleteTool::class, ['id' => $item->id])
            ->assertHasErrors(['Nothing was changed. This would delete item '.$item->id.' "Long read"']);
        expect($item->fresh()->trashed())->toBeFalse();

        SlipboxServer::actingAs($user)->tool(ItemDeleteTool::class, ['id' => $item->id, 'confirm' => true])
            ->assertOk()->assertStructuredContent(['deleted' => true, 'id' => $item->id]);
        expect($item->fresh()->trashed())->toBeTrue();
    });

    it('refuses another user\'s item even when confirmed', function () {
        $item = Item::factory()->create();

        SlipboxServer::actingAs(mcpUser())->tool(ItemDeleteTool::class, ['id' => $item->id, 'confirm' => true])->assertHasErrors(['not found']);

        expect($item->fresh()->trashed())->toBeFalse();
    });
});

describe('highlight_write', function () {
    it('highlights a passage, notes it and saves it to a Literature note', function () {
        $user = mcpUser();
        $item = Item::factory()->for($user)->create(['title' => 'Source']);

        $id = SlipboxServer::actingAs($user)->tool(HighlightWriteTool::class, [
            'action' => 'create', 'item_id' => $item->id, 'quote' => 'Patience matters', 'prefix' => 'Bread: ', 'position' => 12,
        ])->assertOk()->assertStructuredContentPath('highlight.quote', 'Patience matters');
        $highlight = $item->highlights()->sole();
        expect($highlight)->prefix->toBe('Bread: ')->suffix->toBe('')->position->toBe(12);

        SlipboxServer::actingAs($user)->tool(HighlightWriteTool::class, ['action' => 'update_note', 'id' => $highlight->id, 'note' => 'Slow is good'])
            ->assertOk();
        expect($highlight->fresh()->note)->toBe('Slow is good');

        SlipboxServer::actingAs($user)->tool(HighlightWriteTool::class, ['action' => 'save_to_literature', 'id' => $highlight->id, 'title' => 'On bread', 'point' => 'Time builds flavour'])
            ->assertOk()
            ->assertStructuredContentPath('literature_note.title', 'On bread')
            ->assertStructuredContentPath('literature_note.references.0.point', 'Time builds flavour');
        expect(Note::query()->where('type', 'literature')->sole()->item_id)->toBe($item->id);
    });

    it('refuses another user\'s item and highlight', function () {
        $user = mcpUser();
        $highlight = Highlight::factory()->create();

        SlipboxServer::actingAs($user)->tool(HighlightWriteTool::class, ['action' => 'create', 'item_id' => $highlight->item_id, 'quote' => 'x', 'position' => 0])
            ->assertHasErrors(['not found']);
        SlipboxServer::actingAs($user)->tool(HighlightWriteTool::class, ['action' => 'update_note', 'id' => $highlight->id, 'note' => 'x'])
            ->assertHasErrors(['not found']);

        expect(Highlight::query()->count())->toBe(1)->and($highlight->fresh()->note)->toBeNull();
    });
});

describe('highlight_delete', function () {
    it('needs confirm=true, then deletes the highlight', function () {
        $user = mcpUser();
        $highlight = Highlight::factory()->for(Item::factory()->for($user))->create();

        SlipboxServer::actingAs($user)->tool(HighlightDeleteTool::class, ['id' => $highlight->id])->assertHasErrors(['confirm=true']);
        expect($highlight->fresh())->not->toBeNull();

        SlipboxServer::actingAs($user)->tool(HighlightDeleteTool::class, ['id' => $highlight->id, 'confirm' => true])->assertOk();
        expect($highlight->fresh())->toBeNull();
    });

    it('refuses another user\'s highlight', function () {
        $highlight = Highlight::factory()->create();

        SlipboxServer::actingAs(mcpUser())->tool(HighlightDeleteTool::class, ['id' => $highlight->id, 'confirm' => true])->assertHasErrors(['not found']);
        expect($highlight->fresh())->not->toBeNull();
    });
});

describe('feed_read', function () {
    it('lists feeds and shows one feed\'s library posts without refreshing anything', function () {
        $user = mcpUser();
        $feed = Feed::factory()->for($user)->create(['title' => 'Slow Kitchen', 'last_fetched_at' => now()->subDay()]);
        $post = Item::factory()->fromFeed($feed)->create();
        Item::factory()->fromFeed($feed)->location(ItemLocation::Archive)->create();

        SlipboxServer::actingAs($user)->tool(FeedReadTool::class, ['action' => 'list'])
            ->assertOk()
            ->assertStructuredContentPath('feeds.0.title', 'Slow Kitchen')
            ->assertStructuredContentPath('feeds.0.library_count', 1);

        SlipboxServer::actingAs($user)->tool(FeedReadTool::class, ['action' => 'show', 'id' => $feed->id])
            ->assertOk()
            ->assertStructuredContentCount(1, 'items')
            ->assertStructuredContentPath('items.0.id', $post->id);

        Queue::assertNotPushed(RefreshFeed::class);
    });

    it('treats another user\'s feed as not found', function () {
        SlipboxServer::actingAs(mcpUser())->tool(FeedReadTool::class, ['action' => 'show', 'id' => Feed::factory()->create()->id])
            ->assertHasErrors(['not found']);
    });
});

describe('feed_write', function () {
    it('subscribes to a site\'s feed and imports its posts', function () {
        Http::fake([
            'https://slow.example' => Http::response(file_get_contents(fixture('site.html'))),
            'https://slow.example/feed.xml' => Http::response(file_get_contents(fixture('rss.xml'))),
        ]);
        $user = mcpUser();

        SlipboxServer::actingAs($user)->tool(FeedWriteTool::class, ['action' => 'subscribe', 'url' => 'slow.example'])
            ->assertOk()
            ->assertStructuredContentPath('already_following', false)
            ->assertStructuredContentPath('feed.title', 'Slow Kitchen')
            ->assertStructuredContentPath('library_count', 2);

        expect($user->feeds()->sole()->items()->count())->toBe(2);
    });

    it('refreshes one feed and all feeds now, reporting failures', function () {
        Queue::fake([FetchItemContent::class]);
        Http::fake(['https://slow.example/feed.xml' => Http::response('Down', 503)]);
        $user = mcpUser();
        $feed = Feed::factory()->for($user)->create(['url' => 'https://slow.example/feed.xml']);

        SlipboxServer::actingAs($user)->tool(FeedWriteTool::class, ['action' => 'refresh', 'id' => $feed->id])
            ->assertOk()->assertStructuredContentPath('refreshed', false);

        SlipboxServer::actingAs($user)->tool(FeedWriteTool::class, ['action' => 'refresh_all'])
            ->assertOk()->assertStructuredContent(['refreshed' => 0, 'failed' => 1]);
    });

    it('refuses to refresh another user\'s feed', function () {
        SlipboxServer::actingAs(mcpUser())->tool(FeedWriteTool::class, ['action' => 'refresh', 'id' => Feed::factory()->create()->id])
            ->assertHasErrors(['not found']);
    });
});

describe('feed bulk tools', function () {
    it('archives a feed\'s library posts in bulk only when confirmed', function () {
        $user = mcpUser();
        $feed = Feed::factory()->for($user)->create();
        $posts = Item::factory()->fromFeed($feed)->count(3)->create();

        SlipboxServer::actingAs($user)->tool(FeedItemsArchiveTool::class, ['feed_id' => $feed->id])
            ->assertHasErrors(['This would archive 3 of']);
        expect($feed->libraryItems()->count())->toBe(3);

        SlipboxServer::actingAs($user)->tool(FeedItemsArchiveTool::class, ['feed_id' => $feed->id, 'ids' => [$posts[0]->id], 'confirm' => true])
            ->assertOk()->assertStructuredContentPath('count', 1);
        expect($posts[0]->fresh()->location)->toBe(ItemLocation::Archive)->and($feed->libraryItems()->count())->toBe(2);
    });

    it('deletes a feed\'s library posts in bulk only when confirmed', function () {
        $user = mcpUser();
        $feed = Feed::factory()->for($user)->create();
        Item::factory()->fromFeed($feed)->count(2)->create();

        SlipboxServer::actingAs($user)->tool(FeedItemsDeleteTool::class, ['feed_id' => $feed->id])->assertHasErrors(['This would delete 2 of']);
        expect($feed->items()->count())->toBe(2);

        SlipboxServer::actingAs($user)->tool(FeedItemsDeleteTool::class, ['feed_id' => $feed->id, 'confirm' => true])
            ->assertOk()->assertStructuredContentPath('count', 2);
        expect($feed->items()->count())->toBe(0)->and($feed->items()->onlyTrashed()->count())->toBe(2);
    });

    it('refuses another user\'s feed', function () {
        $feed = Feed::factory()->create();
        Item::factory()->fromFeed($feed)->create();

        SlipboxServer::actingAs(mcpUser())->tool(FeedItemsDeleteTool::class, ['feed_id' => $feed->id, 'confirm' => true])->assertHasErrors(['not found']);
        expect($feed->items()->count())->toBe(1);
    });
});

describe('feed_delete', function () {
    it('reports what it would delete, then unsubscribes and deletes every post for good', function () {
        $user = mcpUser();
        $feed = Feed::factory()->for($user)->create(['title' => 'Slow Kitchen']);
        $post = Item::factory()->fromFeed($feed)->create();
        Highlight::factory()->for($post)->create();
        Item::factory()->fromFeed($feed)->location(ItemLocation::Archive)->create();
        Item::factory()->fromFeed($feed)->create()->delete();
        $kept = Item::factory()->for($user)->create();

        SlipboxServer::actingAs($user)->tool(FeedDeleteTool::class, ['id' => $feed->id])
            ->assertHasErrors(['unsubscribe from "Slow Kitchen" and permanently delete its 3 posts (1 in the library, 1 archived, 1 already in the trash) and 1 highlights']);
        expect($feed->fresh())->not->toBeNull();

        SlipboxServer::actingAs($user)->tool(FeedDeleteTool::class, ['id' => $feed->id, 'confirm' => true])
            ->assertOk()->assertStructuredContentPath('posts_deleted', 3);

        expect(Feed::query()->find($feed->id))->toBeNull()
            ->and(Item::withTrashed()->where('feed_id', $feed->id)->count())->toBe(0)
            ->and(Highlight::query()->count())->toBe(0)
            ->and($kept->fresh())->not->toBeNull();
    });

    it('refuses another user\'s feed', function () {
        $feed = Feed::factory()->create();

        SlipboxServer::actingAs(mcpUser())->tool(FeedDeleteTool::class, ['id' => $feed->id, 'confirm' => true])->assertHasErrors(['not found']);
        expect($feed->fresh())->not->toBeNull();
    });
});

it('uses the account of whoever the server acts as', function () {
    $user = mcpUser();
    $other = User::factory()->create();
    Item::factory()->for($other)->create();

    SlipboxServer::actingAs($user)->tool(ItemReadTool::class, ['action' => 'list'])->assertOk()->assertStructuredContentCount(0, 'items');
});
