<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\FeedDeleteTool;
use App\Mcp\Tools\FeedItemsArchiveTool;
use App\Mcp\Tools\FeedItemsDeleteTool;
use App\Mcp\Tools\FeedReadTool;
use App\Mcp\Tools\FeedWriteTool;
use App\Mcp\Tools\HighlightDeleteTool;
use App\Mcp\Tools\HighlightWriteTool;
use App\Mcp\Tools\InboxDeleteTool;
use App\Mcp\Tools\InboxReadTool;
use App\Mcp\Tools\InboxWriteTool;
use App\Mcp\Tools\ItemDeleteTool;
use App\Mcp\Tools\ItemReadTool;
use App\Mcp\Tools\ItemWriteTool;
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
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Slipbox')]
#[Version('1.0.0')]
#[Instructions(<<<'TEXT'
Slipbox is Kevin's reading library and Zettelkasten. The library holds links he saves and posts from feeds he follows; he highlights passages, saves them to Literature notes about each source, and develops them into notes in his own words. Notes are linked into lines of thought (up, next, same level and connections), filed once they have a title, an idea and a place, and reached through a keyword Index. Quick thoughts wait as fleeting notes in the Inbox; projects collect actions and materials.

Tools come in groups per record: *_read tools only read and never fetch, queue or call a model; *_write tools create and edit; *_delete tools and the feed_items_* bulk tools remove or change many records and require confirm=true. Without confirm=true they change nothing and reply with exactly what would happen: show that to Kevin and ask before calling again with confirm=true. feed_write and item_write fetch from the web. margin_ai_ask makes a paid AI model call each time; use it only when Kevin asks for the margin's view.

Write notes in Kevin's words when he dictates them; do not invent ideas for his notes.
TEXT)]
class SlipboxServer extends Server
{
    /** List every tool in one page, for clients that do not page through tools/list. */
    public int $defaultPaginationLength = 50;

    public int $maxPaginationLength = 50;

    protected array $tools = [
        ItemReadTool::class,
        ItemWriteTool::class,
        ItemDeleteTool::class,
        HighlightWriteTool::class,
        HighlightDeleteTool::class,
        FeedReadTool::class,
        FeedWriteTool::class,
        FeedItemsArchiveTool::class,
        FeedItemsDeleteTool::class,
        FeedDeleteTool::class,
        InboxReadTool::class,
        InboxWriteTool::class,
        InboxDeleteTool::class,
        NoteReadTool::class,
        NoteWriteTool::class,
        NoteDeleteTool::class,
        MarginAiAskTool::class,
        LiteratureReadTool::class,
        LiteratureWriteTool::class,
        LiteratureDeleteTool::class,
        KeywordIndexReadTool::class,
        KeywordIndexWriteTool::class,
        KeywordIndexDeleteTool::class,
        ProjectReadTool::class,
        ProjectWriteTool::class,
        ProjectDeleteTool::class,
    ];
}
