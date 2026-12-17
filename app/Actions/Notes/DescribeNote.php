<?php

namespace App\Actions\Notes;

use App\Enums\ThreadKind;
use App\Models\Note;
use App\Models\NoteReference;
use App\Models\NoteThread;
use App\Models\NoteThreadMessage;

/**
 * What a note draws on and what is being discussed in its margin, as shown beside the note.
 */
class DescribeNote
{
    /**
     * The passages the note draws on, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public function references(Note $note): array
    {
        return array_values($note->references()->with('item')->oldest('id')->get()->map(fn (NoteReference $reference): array => [
            'id' => $reference->id,
            'quote' => $reference->quote,
            'highlight_id' => $reference->highlight_id,
            'source_url' => $reference->source_url ?? $reference->item?->url,
            'source_title' => $reference->source_title,
            'item' => $reference->item ? ['id' => $reference->item->id, 'title' => $reference->item->title ?? $reference->item->url, 'site' => parse_url($reference->item->url, PHP_URL_HOST)] : null,
        ])->all());
    }

    /**
     * The margin threads still open, oldest first. The prompt that opened a question or a nudge is left out;
     * an Ask keeps it, because it is my own question.
     *
     * @return list<array<string, mixed>>
     */
    public function openThreads(Note $note): array
    {
        return array_values($note->threads()->whereNull('resolved_at')->with('messages')->oldest('id')->get()->map(fn (NoteThread $thread): array => [
            'id' => $thread->id,
            'kind' => $thread->kind,
            'quote' => $thread->quote,
            'prefix' => $thread->prefix ?? '',
            'suffix' => $thread->suffix ?? '',
            'position' => $thread->position,
            'messages' => $thread->messages
                ->reject(fn (NoteThreadMessage $message, int $index): bool => $index === 0 && $thread->kind !== ThreadKind::Ask)
                ->map(fn (NoteThreadMessage $message): array => ['id' => $message->id, 'role' => $message->role, 'content' => $message->content])
                ->values(),
        ])->all());
    }
}
