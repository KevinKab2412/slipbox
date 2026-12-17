<?php

namespace App\Actions\Index;

use App\Enums\NoteRelation;
use App\Enums\NoteType;
use App\Models\IndexEntry;
use App\Models\Item;
use App\Models\Note;
use App\Models\NoteLink;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Index: a few keywords, each leading to where a line of thought begins, and the loose ends
 * still waiting to be tied in.
 */
class BuildKeywordIndex
{
    /**
     * How many loose ends of each kind to list.
     */
    private const int LooseEndsShown = 20;

    /**
     * The keywords in order, each with the notes it leads to and how many notes sit beneath them.
     *
     * @return Collection<int, array{keyword: string, entries: Collection<int, array{id: int, note: array{id: int, title: string}, below: int}>}>
     */
    public function keywords(User $user): Collection
    {
        $below = $this->countsBelow($user);

        return $user->indexEntries()
            ->with('note:id,title')
            ->orderBy('keyword')
            ->oldest('id')
            ->get()
            ->groupBy('keyword')
            ->map(fn (Collection $entries, string $keyword): array => [
                'keyword' => $keyword,
                'entries' => $entries->map(fn (IndexEntry $entry): array => [
                    'id' => $entry->id,
                    'note' => ['id' => $entry->note->id, 'title' => $entry->note->title ?? 'Untitled draft'],
                    'below' => $below[$entry->note_id] ?? 0,
                ])->values(),
            ])
            ->values();
    }

    /**
     * How many notes sit somewhere beneath each note, following "goes under" links all the way down.
     *
     * @return array<int, int>
     */
    private function countsBelow(User $user): array
    {
        $children = NoteLink::query()
            ->where('relation', NoteRelation::Up)
            ->whereIn('to_note_id', $user->notes()->select('id'))
            ->get(['from_note_id', 'to_note_id'])
            ->groupBy('to_note_id')
            ->map(fn (Collection $links): array => $links->pluck('from_note_id')->all());

        $counts = [];

        foreach ($children->keys() as $noteId) {
            $seen = [];
            $queue = $children[$noteId];

            while ($queue !== []) {
                $child = array_shift($queue);

                if (isset($seen[$child])) {
                    continue;
                }

                $seen[$child] = true;
                array_push($queue, ...($children[$child] ?? []));
            }

            $counts[$noteId] = count($seen);
        }

        return $counts;
    }

    /**
     * Work waiting to be tied in: drafts with no place yet, filed notes with a single neighbour, and
     * sources whose highlights haven't been developed into notes.
     *
     * @return array<string, array{count: int, items: list<array{id: int, title: string}>}>
     */
    public function looseEnds(User $user): array
    {
        $unplaced = $user->notes()
            ->where('type', NoteType::Atomic)
            ->whereNull('filed_at')
            ->whereDoesntHave('outgoingLinks')
            ->whereDoesntHave('incomingLinks')
            ->latest('updated_at')
            ->get(['id', 'title']);

        $lonely = $user->notes()
            ->where('type', NoteType::Atomic)
            ->whereNotNull('filed_at')
            ->withCount(['outgoingLinks', 'incomingLinks'])
            ->latest('updated_at')
            ->get(['id', 'title'])
            ->filter(fn (Note $note): bool => $note->outgoing_links_count + $note->incoming_links_count === 1);

        $sources = $user->items()
            ->whereHas('highlights', fn ($highlights) => $highlights->whereNotExists(
                DB::table('note_references')->whereColumn('note_references.highlight_id', 'highlights.id'),
            ))
            ->latest('updated_at')
            ->get(['id', 'title', 'url']);

        return [
            'unplaced' => $this->looseEndList($unplaced, fn (Note $note): string => $note->title ?? 'Untitled draft'),
            'lonely' => $this->looseEndList($lonely, fn (Note $note): string => $note->title ?? 'Untitled note'),
            'sources' => $this->looseEndList($sources, fn (Item $item): string => $item->title ?? $item->url),
        ];
    }

    /**
     * @template TModel of Note|Item
     *
     * @param  Collection<int, TModel>  $models
     * @param  callable(TModel): string  $title
     * @return array{count: int, items: list<array{id: int, title: string}>}
     */
    private function looseEndList(Collection $models, callable $title): array
    {
        return [
            'count' => $models->count(),
            'items' => array_values($models->take(self::LooseEndsShown)->map(fn (Note|Item $model): array => ['id' => $model->id, 'title' => $title($model)])->all()),
        ];
    }
}
