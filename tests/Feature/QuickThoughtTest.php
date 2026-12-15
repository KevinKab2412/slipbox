<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('opens the quick thought page for a verified user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('quick-thought'))
        ->assertInertia(fn (Assert $page) => $page->component('QuickThought'));
});

it('redirects a signed-out visitor to login', function () {
    $this->get(route('quick-thought'))
        ->assertRedirect(route('login'));
});

it('redirects an unverified user to email verification', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('quick-thought'))
        ->assertRedirect(route('verification.notice'));
});
