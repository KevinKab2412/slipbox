<?php

use App\Models\Item;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('opens the save window with the page the bookmarklet was clicked on', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('save', ['token' => $user->bookmarkletToken(), 'url' => 'https://slow.example/bread', 'title' => 'The Quiet Craft of Bread']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Save')
            ->where('url', 'https://slow.example/bread')
            ->where('title', 'The Quiet Craft of Bread')
            ->where('saved', null)
            ->where('autoSave', true));
});

it('asks before saving when the window was not opened by the user\'s bookmarklet', function (?string $token) {
    $this->actingAs(User::factory()->create())
        ->get(route('save', ['token' => $token, 'url' => 'https://evil.example/page']))
        ->assertInertia(fn (Assert $page) => $page->where('autoSave', false));
})->with([
    'no token' => [null],
    'another user\'s token' => [fn () => User::factory()->create()->bookmarkletToken()],
]);

it('gives the home page a bookmarklet that carries the user\'s token', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('bookmarklet', route('save', ['token' => $user->bookmarkletToken()])));
});

it('gives the profile settings page the same bookmarklet', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Profile')
            ->where('bookmarklet', route('save', ['token' => $user->bookmarkletToken()])));
});

it('asks a signed-out user to log in before saving', function () {
    $this->get(route('save', ['url' => 'https://slow.example/bread']))->assertRedirect(route('login'));
});

it('confirms the saved item', function () {
    $item = Item::factory()->create();

    $this->actingAs($item->user)
        ->get(route('save.done', $item))
        ->assertInertia(fn (Assert $page) => $page->where('saved.id', $item->id));
});

it('returns 404 when confirming another user\'s item', function () {
    $item = Item::factory()->create();

    $this->actingAs(User::factory()->create())->get(route('save.done', $item))->assertNotFound();
});
