<?php

use App\Ai\Agents\MarginAgent;
use App\Enums\NoteRelation;
use App\Enums\NoteType;
use App\Mcp\Servers\SlipboxServer;
use App\Mcp\Tools\FeedReadTool;
use App\Mcp\Tools\InboxDeleteTool;
use App\Mcp\Tools\InboxReadTool;
use App\Mcp\Tools\InboxWriteTool;
use App\Mcp\Tools\ItemReadTool;
use App\Mcp\Tools\KeywordIndexDeleteTool;
use App\Mcp\Tools\KeywordIndexReadTool;
use App\Mcp\Tools\KeywordIndexWriteTool;
use App\Mcp\Tools\LiteratureDeleteTool;
use App\Mcp\Tools\LiteratureReadTool;
use App\Mcp\Tools\LiteratureWriteTool;
use App\Mcp\Tools\MarginAiAskTool;
use App\Mcp\Tools\NoteDeleteTool;
use App\Mcp\Tools\NoteReadTool;
use App\Mcp\Tools\NoteWriteTool;
use App\Mcp\Tools\ProjectDeleteTool;
use App\Mcp\Tools\ProjectReadTool;
use App\Mcp\Tools\ProjectWriteTool;
use App\Models\Feed;
use App\Models\Highlight;
use App\Models\IndexEntry;
use App\Models\Item;
use App\Models\Note;
use App\Models\NoteLink;
use App\Models\NoteThread;
use App\Models\ProjectAction;
use App\Models\ProjectMaterial;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
});

function literatureNote(User $user, string $title = 'On bread', int $passages = 1): Note
{
    $item = Item::factory()->for($user)->create();
    $note = $user->notes()->create(['type' => NoteType::Literature, 'item_id' => $item->id, 'title' => $title]);

    foreach (range(1, $passages) as $position) {
        $highlight = Highlight::factory()->for($item)->create(['position' => $position]);
        $note->references()->create(['highlight_id' => $highlight->id, 'item_id' => $item->id, 'quote' => 'Passage '.$position]);
    }

    return $note;
}

function project(User $user, string $title = 'Bake bread'): Note
{
    return $user->notes()->create(['type' => NoteType::Project, 'title' => $title, 'project_state' => 'planning']);
}

it('reads everything without queueing jobs, fetching or calling the model', function () {
    MarginAgent::fake()->preventStrayPrompts();
    $user = mcpUser();
    $item = Item::factory()->for($user)->create(['has_full_content' => false]);
    $feed = Feed::factory()->for($user)->create(['last_fetched_at' => null]);
    $note = Note::factory()->for($user)->create();
    $literature = literatureNote($user);
    $project = project($user);
    Note::factory()->for($user)->fleeting()->create();
    IndexEntry::factory()->for($user)->create(['note_id' => $note->id]);

    $reads = [
        [ItemReadTool::class, ['action' => 'list']],
        [ItemReadTool::class, ['action' => 'show', 'id' => $item->id, 'include_content' => true]],
        [FeedReadTool::class, ['action' => 'list']],
        [FeedReadTool::class, ['action' => 'show', 'id' => $feed->id]],
        [NoteReadTool::class, ['action' => 'list']],
        [NoteReadTool::class, ['action' => 'show', 'id' => $note->id]],
        [NoteReadTool::class, ['action' => 'search', 'q' => 'bread']],
        [LiteratureReadTool::class, ['action' => 'list']],
        [LiteratureReadTool::class, ['action' => 'show', 'id' => $literature->id]],
        [InboxReadTool::class, []],
        [KeywordIndexReadTool::class, []],
        [ProjectReadTool::class, ['action' => 'list']],
        [ProjectReadTool::class, ['action' => 'show', 'id' => $project->id]],
    ];

    foreach ($reads as [$tool, $arguments]) {
        SlipboxServer::actingAs($user)->tool($tool, $arguments)->assertOk()->assertHasNoErrors();
    }

    Queue::assertNothingPushed();
    MarginAgent::assertNeverPrompted();
});

describe('note_read', function () {
    it('lists drafts first and shows a note with its neighbourhood', function () {
        $user = mcpUser();
        $filed = Note::factory()->for($user)->create(['title' => 'Filed', 'filed_at' => now()]);
        $draft = Note::factory()->for($user)->create(['title' => 'Draft', 'body' => "## Idea\n\nSlow bread\n"]);
        $link = NoteLink::factory()->relation(NoteRelation::Up)->create(['from_note_id' => $draft->id, 'to_note_id' => $filed->id]);

        SlipboxServer::actingAs($user)->tool(NoteReadTool::class, ['action' => 'list'])
            ->assertOk()
            ->assertStructuredContentPath('notes.0.title', 'Draft')
            ->assertStructuredContentPath('notes.1.title', 'Filed');

        SlipboxServer::actingAs($user)->tool(NoteReadTool::class, ['action' => 'show', 'id' => $draft->id])
            ->assertOk()
            ->assertStructuredContentPath('note.idea', 'Slow bread')
            ->assertStructuredContentPath('neighbourhood.up.link_id', $link->id)
            ->assertStructuredContentPath('neighbourhood.up.note.id', $filed->id)
            ->assertStructuredContentPath('missing_for_filing', []);
    });

    it('searches only the user\'s notes', function () {
        $user = mcpUser();
        Note::factory()->for($user)->create(['title' => 'Bread needs time']);
        Note::factory()->create(['title' => 'Bread from someone else']);

        SlipboxServer::actingAs($user)->tool(NoteReadTool::class, ['action' => 'search', 'q' => 'Bread', 'only' => 'notes'])
            ->assertOk()
            ->assertStructuredContentCount(1, 'results')
            ->assertStructuredContentPath('results.0.title', 'Bread needs time');
    });

    it('treats another user\'s note as not found', function () {
        SlipboxServer::actingAs(mcpUser())->tool(NoteReadTool::class, ['action' => 'show', 'id' => Note::factory()->create()->id])
            ->assertHasErrors(['not found']);
    });
});

describe('note_write', function () {
    it('starts a draft after another note, edits it, links it and files it', function () {
        $user = mcpUser();
        $first = Note::factory()->for($user)->create(['title' => 'First', 'filed_at' => now()]);

        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'create', 'title' => '  Second  ', 'after' => $first->id])
            ->assertOk()->assertStructuredContentPath('note.title', 'Second');
        $second = $user->notes()->where('title', 'Second')->sole();
        expect(NoteLink::query()->where('from_note_id', $second->id)->sole()->relation)->toBe(NoteRelation::Next);

        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'file', 'id' => $second->id])
            ->assertHasErrors(['This note still needs an idea.']);

        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'update', 'id' => $second->id, 'body' => "## Idea\n\nBread rewards patience.\n"])
            ->assertOk()->assertStructuredContentPath('note.idea', 'Bread rewards patience.');

        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'link', 'id' => $second->id, 'to_note_id' => $first->id, 'relation' => 'supports'])
            ->assertHasErrors(['Say why, in one sentence.']);
        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'link', 'id' => $second->id, 'to_note_id' => $first->id, 'relation' => 'supports', 'reason' => 'Both are about time.'])
            ->assertOk()->assertStructuredContentPath('link.relation', 'supports');

        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'file', 'id' => $second->id])
            ->assertOk()->assertStructuredContentPath('filed', true);
        expect($second->fresh()->filed_at)->not->toBeNull();
    });

    it('develops a Literature note into a draft with its passages', function () {
        $user = mcpUser();
        $literature = literatureNote($user, passages: 2);

        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'develop_literature', 'id' => $literature->id])->assertOk();

        $draft = $user->notes()->where('type', NoteType::Atomic)->sole();
        expect($draft->origin_note_id)->toBe($literature->id)->and($draft->references()->count())->toBe(2);
    });

    it('toggles nudges and resolves a margin thread', function () {
        $user = mcpUser();
        $note = Note::factory()->for($user)->create();
        $thread = NoteThread::factory()->for($note)->create();

        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'set_nudges', 'id' => $note->id, 'enabled' => true])
            ->assertOk()->assertStructuredContentPath('nudges_enabled', true);
        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'resolve_thread', 'thread_id' => $thread->id])->assertOk();

        expect($thread->fresh()->resolved_at)->not->toBeNull();
    });

    it('refuses another user\'s notes and links to them', function () {
        $user = mcpUser();
        $mine = Note::factory()->for($user)->create();
        $theirs = Note::factory()->create(['title' => 'Theirs']);
        $theirThread = NoteThread::factory()->for($theirs)->create();

        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'update', 'id' => $theirs->id, 'title' => 'Mine now'])->assertHasErrors(['not found']);
        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'link', 'id' => $mine->id, 'to_note_id' => $theirs->id, 'relation' => 'same'])
            ->assertHasErrors(['to note id']);
        SlipboxServer::actingAs($user)->tool(NoteWriteTool::class, ['action' => 'resolve_thread', 'thread_id' => $theirThread->id])->assertHasErrors(['not found']);

        expect($theirs->fresh()->title)->toBe('Theirs')
            ->and(NoteLink::query()->count())->toBe(0)
            ->and($theirThread->fresh()->resolved_at)->toBeNull();
    });
});

describe('note_delete', function () {
    it('deletes a note, a draft\'s passage and a link only when confirmed', function () {
        $user = mcpUser();
        $note = Note::factory()->for($user)->create(['title' => 'Going']);
        $draft = Note::factory()->for($user)->create();
        $reference = $draft->references()->create(['quote' => 'A passage']);
        $link = NoteLink::factory()->create(['from_note_id' => $draft->id, 'to_note_id' => Note::factory()->for($user)->create()->id]);

        SlipboxServer::actingAs($user)->tool(NoteDeleteTool::class, ['action' => 'delete', 'id' => $note->id])
            ->assertHasErrors(['permanently delete note '.$note->id.' "Going"']);
        SlipboxServer::actingAs($user)->tool(NoteDeleteTool::class, ['action' => 'remove_reference', 'id' => $draft->id, 'reference_id' => $reference->id])
            ->assertHasErrors(['confirm=true']);
        SlipboxServer::actingAs($user)->tool(NoteDeleteTool::class, ['action' => 'unlink', 'link_id' => $link->id])->assertHasErrors(['confirm=true']);
        expect($note->fresh())->not->toBeNull()->and($reference->fresh())->not->toBeNull()->and($link->fresh())->not->toBeNull();

        SlipboxServer::actingAs($user)->tool(NoteDeleteTool::class, ['action' => 'delete', 'id' => $note->id, 'confirm' => true])->assertOk();
        SlipboxServer::actingAs($user)->tool(NoteDeleteTool::class, ['action' => 'remove_reference', 'id' => $draft->id, 'reference_id' => $reference->id, 'confirm' => true])->assertOk();
        SlipboxServer::actingAs($user)->tool(NoteDeleteTool::class, ['action' => 'unlink', 'link_id' => $link->id, 'confirm' => true])->assertOk();

        expect($note->fresh())->toBeNull()->and($reference->fresh())->toBeNull()->and($link->fresh())->toBeNull();
    });

    it('keeps a filed note\'s passages', function () {
        $user = mcpUser();
        $filed = Note::factory()->for($user)->create(['filed_at' => now()]);
        $reference = $filed->references()->create(['quote' => 'Kept']);

        SlipboxServer::actingAs($user)->tool(NoteDeleteTool::class, ['action' => 'remove_reference', 'id' => $filed->id, 'reference_id' => $reference->id, 'confirm' => true])
            ->assertHasErrors(['filed notes keep their passages']);
        expect($reference->fresh())->not->toBeNull();
    });

    it('refuses another user\'s note and link', function () {
        $theirs = Note::factory()->create();
        $link = NoteLink::factory()->create(['from_note_id' => $theirs->id]);

        SlipboxServer::actingAs(mcpUser())->tool(NoteDeleteTool::class, ['action' => 'delete', 'id' => $theirs->id, 'confirm' => true])->assertHasErrors(['not found']);
        SlipboxServer::actingAs(mcpUser())->tool(NoteDeleteTool::class, ['action' => 'unlink', 'link_id' => $link->id, 'confirm' => true])->assertHasErrors(['not found']);

        expect($theirs->fresh())->not->toBeNull()->and($link->fresh())->not->toBeNull();
    });
});

describe('margin_ai_ask', function () {
    beforeEach(fn () => config(['ai.providers.anthropic.key' => 'test-key']));

    it('opens a thread on a passage and replies in it', function () {
        MarginAgent::fake(['Who is the reader?', 'Then write for them.']);
        $user = mcpUser();
        $note = Note::factory()->for($user)->create(['body' => 'Notes are for a stranger.']);
        $body = $note->body;

        SlipboxServer::actingAs($user)->tool(MarginAiAskTool::class, [
            'action' => 'start', 'note_id' => $note->id, 'kind' => 'question', 'quote' => 'Notes are for a stranger.', 'position' => 0,
        ])->assertOk()->assertStructuredContentPath('outcome', 'answered')->assertStructuredContentPath('reply', 'Who is the reader?');

        $thread = NoteThread::query()->sole();
        SlipboxServer::actingAs($user)->tool(MarginAiAskTool::class, ['action' => 'reply', 'thread_id' => $thread->id, 'body' => 'Me in a year.'])
            ->assertOk()->assertStructuredContentPath('reply', 'Then write for them.');

        expect($thread->messages()->count())->toBe(4)->and($note->fresh()->body)->toBe($body);
    });

    it('says when the margin is not set up, without calling the model', function () {
        config(['ai.providers.anthropic.key' => null]);
        MarginAgent::fake()->preventStrayPrompts();
        $user = mcpUser();
        $note = Note::factory()->for($user)->create();

        SlipboxServer::actingAs($user)->tool(MarginAiAskTool::class, ['action' => 'start', 'note_id' => $note->id, 'kind' => 'question', 'quote' => 'Text', 'position' => 0])
            ->assertHasErrors(['ANTHROPIC_API_KEY']);
        expect(NoteThread::query()->count())->toBe(0);
    });

    it('refuses another user\'s note without calling the model', function () {
        MarginAgent::fake()->preventStrayPrompts();
        $theirs = Note::factory()->create();

        SlipboxServer::actingAs(mcpUser())->tool(MarginAiAskTool::class, ['action' => 'start', 'note_id' => $theirs->id, 'kind' => 'question', 'quote' => 'Text', 'position' => 0])
            ->assertHasErrors(['not found']);
        MarginAgent::assertNeverPrompted();
    });
});

describe('literature tools', function () {
    it('lists, shows and edits a Literature note and one of its passages', function () {
        $user = mcpUser();
        $note = literatureNote($user);
        $reference = $note->references()->sole();

        SlipboxServer::actingAs($user)->tool(LiteratureReadTool::class, ['action' => 'list'])
            ->assertOk()->assertStructuredContentPath('literature_notes.0.title', 'On bread');
        SlipboxServer::actingAs($user)->tool(LiteratureReadTool::class, ['action' => 'show', 'id' => $note->id])
            ->assertOk()->assertStructuredContentPath('literature_note.references.0.quote', 'Passage 1');

        SlipboxServer::actingAs($user)->tool(LiteratureWriteTool::class, ['id' => $note->id, 'title' => 'On slow bread', 'reference' => ['id' => $reference->id, 'response' => 'Agreed']])
            ->assertOk()->assertStructuredContentPath('literature_note.title', 'On slow bread');
        expect($reference->fresh()->response)->toBe('Agreed');
    });

    it('keeps at least one passage and deletes only when confirmed', function () {
        $user = mcpUser();
        $note = literatureNote($user, passages: 2);
        [$first, $second] = $note->references()->orderBy('id')->get()->all();

        SlipboxServer::actingAs($user)->tool(LiteratureDeleteTool::class, ['action' => 'remove_reference', 'id' => $note->id, 'reference_id' => $first->id, 'confirm' => true])->assertOk();
        SlipboxServer::actingAs($user)->tool(LiteratureDeleteTool::class, ['action' => 'remove_reference', 'id' => $note->id, 'reference_id' => $second->id, 'confirm' => true])
            ->assertHasErrors(['A Literature note needs at least one saved passage.']);

        SlipboxServer::actingAs($user)->tool(LiteratureDeleteTool::class, ['action' => 'delete', 'id' => $note->id])->assertHasErrors(['confirm=true']);
        expect($note->fresh())->not->toBeNull();
        SlipboxServer::actingAs($user)->tool(LiteratureDeleteTool::class, ['action' => 'delete', 'id' => $note->id, 'confirm' => true])->assertOk();
        expect($note->fresh())->toBeNull();
    });

    it('refuses another user\'s Literature note', function () {
        $theirs = literatureNote(User::factory()->create());

        SlipboxServer::actingAs(mcpUser())->tool(LiteratureWriteTool::class, ['id' => $theirs->id, 'title' => 'Taken'])->assertHasErrors(['not found']);
        SlipboxServer::actingAs(mcpUser())->tool(LiteratureDeleteTool::class, ['action' => 'delete', 'id' => $theirs->id, 'confirm' => true])->assertHasErrors(['not found']);
        expect($theirs->fresh()->title)->toBe('On bread');
    });
});

describe('inbox tools', function () {
    it('captures, sets aside, restores and develops a fleeting note', function () {
        $user = mcpUser();

        SlipboxServer::actingAs($user)->tool(InboxWriteTool::class, ['action' => 'capture', 'body' => '  Bread and patience  '])
            ->assertOk()->assertStructuredContentPath('capture.body', 'Bread and patience');
        $capture = $user->notes()->sole();

        SlipboxServer::actingAs($user)->tool(InboxWriteTool::class, ['action' => 'set_aside', 'id' => $capture->id])->assertOk()->assertStructuredContentPath('set_aside', true);
        SlipboxServer::actingAs($user)->tool(InboxReadTool::class, [])->assertStructuredContentCount(1, 'later');
        SlipboxServer::actingAs($user)->tool(InboxWriteTool::class, ['action' => 'restore', 'id' => $capture->id])->assertOk()->assertStructuredContentPath('set_aside', false);
        SlipboxServer::actingAs($user)->tool(InboxWriteTool::class, ['action' => 'develop', 'id' => $capture->id])->assertOk()->assertStructuredContentPath('type', 'atomic');

        expect($capture->fresh())->type->toBe(NoteType::Atomic)->capture->toBe('Bread and patience')->body->toBe(Note::Template);
    });

    it('turns a capture into a project action', function () {
        $user = mcpUser();
        $capture = Note::factory()->for($user)->fleeting()->create();
        $project = project($user);

        SlipboxServer::actingAs($user)->tool(InboxWriteTool::class, ['action' => 'to_task', 'id' => $capture->id, 'project_id' => $project->id, 'body' => 'Buy flour'])
            ->assertOk()->assertStructuredContentPath('in_inbox', false);

        expect(ProjectAction::forProject($project)->sole())->body->toBe('Buy flour')->capture_id->toBe($capture->id);
    });

    it('lets a capture go only when confirmed', function () {
        $user = mcpUser();
        $capture = Note::factory()->for($user)->fleeting()->create();

        SlipboxServer::actingAs($user)->tool(InboxDeleteTool::class, ['id' => $capture->id])->assertHasErrors(['confirm=true']);
        expect($capture->fresh())->not->toBeNull();

        SlipboxServer::actingAs($user)->tool(InboxDeleteTool::class, ['id' => $capture->id, 'confirm' => true])->assertOk();
        expect($capture->fresh())->toBeNull();
    });

    it('refuses another user\'s capture and project', function () {
        $user = mcpUser();
        $theirs = Note::factory()->fleeting()->create();
        $mine = Note::factory()->for($user)->fleeting()->create();

        SlipboxServer::actingAs($user)->tool(InboxWriteTool::class, ['action' => 'develop', 'id' => $theirs->id])->assertHasErrors(['not found']);
        SlipboxServer::actingAs($user)->tool(InboxDeleteTool::class, ['id' => $theirs->id, 'confirm' => true])->assertHasErrors(['not found']);
        SlipboxServer::actingAs($user)->tool(InboxWriteTool::class, ['action' => 'to_task', 'id' => $mine->id, 'project_id' => project(User::factory()->create())->id, 'body' => 'x'])
            ->assertHasErrors(['project id']);

        expect($theirs->fresh()->type)->toBe(NoteType::Fleeting)->and(ProjectAction::query()->count())->toBe(0);
    });
});

describe('keyword index tools', function () {
    it('adds a keyword, reads the index and removes the keyword when confirmed', function () {
        $user = mcpUser();
        $note = Note::factory()->for($user)->create(['title' => 'Bread needs time']);

        SlipboxServer::actingAs($user)->tool(KeywordIndexWriteTool::class, ['keyword' => '  Baking ', 'note_id' => $note->id])
            ->assertOk()->assertStructuredContentPath('entry.keyword', 'Baking');
        $entry = IndexEntry::query()->sole();

        SlipboxServer::actingAs($user)->tool(KeywordIndexWriteTool::class, ['keyword' => 'Baking', 'note_id' => $note->id])
            ->assertHasErrors(['That note is already under this keyword.']);

        SlipboxServer::actingAs($user)->tool(KeywordIndexReadTool::class, [])
            ->assertOk()->assertStructuredContentPath('keywords.0.entries.0.note.title', 'Bread needs time');

        SlipboxServer::actingAs($user)->tool(KeywordIndexDeleteTool::class, ['id' => $entry->id])->assertHasErrors(['confirm=true']);
        SlipboxServer::actingAs($user)->tool(KeywordIndexDeleteTool::class, ['id' => $entry->id, 'confirm' => true])->assertOk();
        expect(IndexEntry::query()->count())->toBe(0)->and($note->fresh())->not->toBeNull();
    });

    it('refuses another user\'s note and entry', function () {
        $user = mcpUser();
        $theirEntry = IndexEntry::factory()->create();

        SlipboxServer::actingAs($user)->tool(KeywordIndexWriteTool::class, ['keyword' => 'Theirs', 'note_id' => $theirEntry->note_id])->assertHasErrors(['note id']);
        SlipboxServer::actingAs($user)->tool(KeywordIndexDeleteTool::class, ['id' => $theirEntry->id, 'confirm' => true])->assertHasErrors(['not found']);

        expect(IndexEntry::query()->count())->toBe(1);
    });
});

describe('project tools', function () {
    it('creates a project, plans its checklist and gathers materials', function () {
        $user = mcpUser();

        SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'create', 'title' => 'Bake bread'])
            ->assertOk()->assertStructuredContentPath('actions.0.body', 'Define the next concrete action');
        $project = $user->notes()->where('type', NoteType::Project)->sole();
        $first = ProjectAction::forProject($project)->sole();

        SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'update', 'id' => $project->id, 'project_state' => 'active', 'due_date' => '2027-01-31'])
            ->assertOk()->assertStructuredContentPath('project.state', 'active')->assertStructuredContentPath('project.due_date', '2027-01-31');
        SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'add_action', 'id' => $project->id, 'body' => 'Buy flour'])->assertOk();
        $second = ProjectAction::forProject($project)->where('body', 'Buy flour')->sole();
        SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'update_action', 'id' => $project->id, 'action_id' => $first->id, 'done' => true])->assertOk();
        SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'reorder_actions', 'id' => $project->id, 'action_ids' => [$second->id, $first->id]])
            ->assertOk()->assertStructuredContentPath('actions.0.body', 'Buy flour')->assertStructuredContentPath('actions.1.done', true);
        SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'reorder_actions', 'id' => $project->id, 'action_ids' => [$second->id]])
            ->assertHasErrors(['The checklist changed.']);

        $item = Item::factory()->for($user)->create();
        SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'add_material', 'id' => $project->id, 'item_id' => $item->id])
            ->assertOk()->assertStructuredContentPath('materials.0.type', 'source');

        SlipboxServer::actingAs($user)->tool(ProjectReadTool::class, ['action' => 'show', 'id' => $project->id])
            ->assertOk()->assertStructuredContentPath('materials.0.item_id', $item->id);
    });

    it('deletes a project only when confirmed, returning its captures to the Inbox', function () {
        $user = mcpUser();
        $project = project($user, 'Old plan');
        $capture = Note::factory()->for($user)->fleeting()->create(['reviewed_at' => now()]);
        ProjectAction::addToChecklist($project, 'From a capture', $capture);
        $material = ProjectMaterial::query()->create(['project_id' => $project->id, 'item_id' => Item::factory()->for($user)->create()->id]);

        SlipboxServer::actingAs($user)->tool(ProjectDeleteTool::class, ['action' => 'remove_material', 'id' => $project->id, 'material_id' => $material->id, 'confirm' => true])->assertOk();
        expect($material->fresh())->toBeNull();

        SlipboxServer::actingAs($user)->tool(ProjectDeleteTool::class, ['action' => 'delete', 'id' => $project->id])
            ->assertHasErrors(['permanently delete project '.$project->id.' "Old plan" with its 1 action and 0 materials listed; 1 capture would go back to the Inbox.']);
        expect($project->fresh())->not->toBeNull();

        SlipboxServer::actingAs($user)->tool(ProjectDeleteTool::class, ['action' => 'delete', 'id' => $project->id, 'confirm' => true])->assertOk();
        expect($project->fresh())->toBeNull()->and($capture->fresh()->reviewed_at)->toBeNull();
    });

    it('removes a checklist action when confirmed', function () {
        $user = mcpUser();
        $project = project($user);
        $action = ProjectAction::addToChecklist($project, 'Knead');

        SlipboxServer::actingAs($user)->tool(ProjectDeleteTool::class, ['action' => 'delete_action', 'id' => $project->id, 'action_id' => $action->id])->assertHasErrors(['confirm=true']);
        SlipboxServer::actingAs($user)->tool(ProjectDeleteTool::class, ['action' => 'delete_action', 'id' => $project->id, 'action_id' => $action->id, 'confirm' => true])->assertOk();
        expect($action->fresh())->toBeNull();
    });

    it('refuses another user\'s project and its actions', function () {
        $user = mcpUser();
        $theirs = project(User::factory()->create(), 'Theirs');
        $action = ProjectAction::addToChecklist($theirs, 'Theirs too');

        SlipboxServer::actingAs($user)->tool(ProjectReadTool::class, ['action' => 'show', 'id' => $theirs->id])->assertHasErrors(['not found']);
        SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'update', 'id' => $theirs->id, 'title' => 'Mine'])->assertHasErrors(['not found']);
        SlipboxServer::actingAs($user)->tool(ProjectDeleteTool::class, ['action' => 'delete_action', 'id' => $theirs->id, 'action_id' => $action->id, 'confirm' => true])->assertHasErrors(['not found']);
        SlipboxServer::actingAs($user)->tool(ProjectDeleteTool::class, ['action' => 'delete', 'id' => $theirs->id, 'confirm' => true])->assertHasErrors(['not found']);

        expect($theirs->fresh()->title)->toBe('Theirs')->and($action->fresh())->not->toBeNull();
    });
});

it('cleans arguments the way the web app cleans form input', function () {
    $user = mcpUser();

    SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'create', 'title' => '  Bake bread  '])->assertOk();
    $project = $user->notes()->where('type', NoteType::Project)->sole();
    expect($project->title)->toBe('Bake bread');

    SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'update', 'id' => $project->id, 'due_date' => '2027-01-31'])->assertOk();
    SlipboxServer::actingAs($user)->tool(ProjectWriteTool::class, ['action' => 'update', 'id' => $project->id, 'due_date' => ''])
        ->assertOk()->assertStructuredContentPath('project.due_date', null);

    expect($project->fresh()->getRawOriginal('due_date'))->toBeNull();
});

it('describes every tool in the third person so the agent never reads Kevin\'s words as its own', function () {
    $tools = (new ReflectionClass(SlipboxServer::class))->getProperty('tools')->getDefaultValue();

    foreach ($tools as $tool) {
        $text = json_encode(app($tool)->toArray(), JSON_UNESCAPED_SLASHES);

        expect(preg_match('/\\b(I|my|me|myself|mine)\\b/', (string) $text))->toBe(0, "{$tool} uses first person");
    }
});
