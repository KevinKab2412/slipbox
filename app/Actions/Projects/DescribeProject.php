<?php

namespace App\Actions\Projects;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectAction;
use App\Models\ProjectMaterial;

/**
 * A project as it is shown: its details, its checklist in order, and the materials gathered for it.
 */
class DescribeProject
{
    /** @return array<string, mixed> */
    public function details(Note $project): array
    {
        return [
            'id' => $project->id,
            'title' => $project->title,
            'outcome' => $project->body,
            'start_date' => $project->start_date?->toDateString(),
            'due_date' => $project->due_date?->toDateString(),
            'state' => $project->project_state ?? 'planning',
        ];
    }

    /**
     * The checklist, in order.
     *
     * @return list<array<string, mixed>>
     */
    public function actions(Note $project): array
    {
        return array_values(ProjectAction::forProject($project)
            ->with('capture.item')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map($this->action(...))
            ->all());
    }

    /**
     * The materials, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public function materials(Note $project): array
    {
        return array_values(ProjectMaterial::forProject($project)
            ->with(['note.item', 'item'])
            ->oldest('id')
            ->get()
            ->map($this->material(...))
            ->all());
    }

    /** @return array<string, mixed> */
    private function action(ProjectAction $action): array
    {
        $capture = $action->capture;
        $source = $capture?->item;

        return [
            'id' => $action->id,
            'body' => $action->body,
            'done' => $action->completed_at !== null,
            'capture' => $capture ? [
                'body' => $capture->body,
                'source' => $source ? [
                    'title' => $source->title ?? $source->url,
                    'href' => route('items.show', $source),
                ] : null,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function material(ProjectMaterial $material): array
    {
        $note = $material->note;
        $item = $material->item;
        $href = match ($note?->type) {
            NoteType::Atomic => route('notes.show', $note),
            NoteType::Literature => $note->item ? route('items.show', ['item' => $note->item, 'tab' => 'literature', 'note' => $note->id]) : null,
            NoteType::Project => route('projects.show', $note),
            default => $item ? route('items.show', $item) : null,
        };

        return [
            'id' => $material->id,
            'type' => $note?->type->value ?? 'source',
            'title' => $note->title ?? $item->title ?? $item->url ?? 'Untitled draft',
            'href' => $href,
        ];
    }
}
