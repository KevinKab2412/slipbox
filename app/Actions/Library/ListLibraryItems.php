<?php

namespace App\Actions\Library;

use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * One stream of everything saved and every followed feed's posts, newest arrivals first, plus the archive.
 */
class ListLibraryItems
{
    /**
     * The items in one location, newest arrivals first.
     *
     * @return HasMany<Item, User>
     */
    public function query(User $user, ItemLocation $location, ?ItemKind $kind = null): HasMany
    {
        return $this->scoped($user, $kind)
            ->where('location', $location)
            ->orderByDesc('location_changed_at')
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /**
     * How many items each location holds.
     *
     * @return Collection<string, int>
     */
    public function counts(User $user, ?ItemKind $kind = null): Collection
    {
        /** @var Collection<string, int> */
        return $this->scoped($user, $kind)
            ->selectRaw('location, count(*) as total')
            ->groupBy('location')
            ->pluck('total', 'location');
    }

    /**
     * @return HasMany<Item, User>
     */
    private function scoped(User $user, ?ItemKind $kind): HasMany
    {
        return $user->items()->when($kind, fn ($query) => $query->where('kind', $kind));
    }
}
