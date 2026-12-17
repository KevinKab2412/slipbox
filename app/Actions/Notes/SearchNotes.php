<?php

namespace App\Actions\Notes;

use App\Enums\NoteType;
use App\Models\Item;
use App\Models\Note;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Finds notes, sources and captures by the words in them, for the switcher and the Connect dialog.
 */
class SearchNotes
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
            'only' => ['nullable', 'in:notes,material'],
            'except' => ['nullable', 'integer'],
        ];
    }

    /**
     * @param  array{q?: string|null, only?: string|null, except?: int|string|null}  $validated  validated by rules()
     * @return list<array<string, mixed>>
     */
    public function handle(User $user, array $validated): array
    {
        $query = trim((string) ($validated['q'] ?? ''));
        $only = $validated['only'] ?? null;
        $atomicOnly = $only === 'notes' || ($only === null && $query === '');

        $notes = $user->notes()
            ->whereIn('type', $atomicOnly ? [NoteType::Atomic] : [NoteType::Atomic, NoteType::Literature, NoteType::Project])
            ->where(fn (Builder $builder) => $builder->where('type', '!=', NoteType::Literature)->orWhereHas('item'))
            ->when($validated['except'] ?? null, fn (Builder $builder, int|string $except) => $builder->whereKeyNot((int) $except))
            ->when($query !== '', fn (Builder $builder) => $this->matching($builder, ['title', 'body'], $query))
            ->latest('updated_at')
            ->limit(8)
            ->get()
            ->map(fn (Note $note): array => [
                'kind' => match ($note->type) {
                    NoteType::Literature => 'literature',
                    NoteType::Project => 'project',
                    default => 'note',
                },
                'id' => $note->id,
                'title' => $note->title ?? 'Untitled draft',
                'snippet' => Str::limit($note->type === NoteType::Atomic ? $note->ideaText() : (string) $note->body, 90),
                ...($note->type === NoteType::Literature ? ['item_id' => $note->item_id] : []),
            ]);

        if ($atomicOnly) {
            return array_values($notes->all());
        }

        $sources = $user->items()
            ->when($query !== '', fn (Builder $builder) => $this->matching($builder, ['title', 'url'], $query))
            ->latest()
            ->limit(3)
            ->get()
            ->map(fn (Item $item): array => [
                'kind' => 'source',
                'id' => $item->id,
                'title' => $item->title ?? $item->url,
                'snippet' => null,
            ]);

        if ($only === 'material') {
            return array_values($notes->concat($sources)->all());
        }

        $captures = $user->notes()
            ->where('type', NoteType::Fleeting)
            ->whereNull('reviewed_at')
            ->where(fn (Builder $builder) => $this->matching($builder, ['body'], $query))
            ->latest()
            ->limit(3)
            ->get()
            ->map(fn (Note $note): array => [
                'kind' => 'fleeting',
                'id' => $note->id,
                'title' => Str::limit((string) $note->body, 90),
                'snippet' => null,
            ]);

        return array_values($notes->concat($sources)->concat($captures)->all());
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $builder
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    private function matching(Builder $builder, array $columns, string $query): Builder
    {
        $pattern = '%'.addcslashes($query, '%_\\').'%';

        return $builder->where(function (Builder $where) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $where->orWhereLike($column, $pattern);
            }
        });
    }
}
