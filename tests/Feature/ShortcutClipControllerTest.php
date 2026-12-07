<?php

use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake([FetchItemContent::class]);
    $this->user = User::factory()->create();
    config(['fortify.login_allowed_emails' => $this->user->email]);
});

it('saves a shared link to the token owner’s library without a browser session', function (string $sharedUrl, string $savedUrl, ItemKind $kind) {
    $this->user->forceFill(['shortcut_token_hash' => hash('sha256', 'shortcut-key')])->save();

    $this->withToken('shortcut-key')->postJson('/api/shortcuts/save', [
        'url' => $sharedUrl,
    ])->assertOk()->assertExactJson(['message' => 'Saved to Slipbox.']);

    $item = $this->user->items()->sole();
    expect($item->url)->toBe($savedUrl)
        ->and($item->kind)->toBe($kind)
        ->and($item->location)->toBe(ItemLocation::Library);
    Queue::assertPushed(FetchItemContent::class, fn (FetchItemContent $job) => $job->item->is($item));
})->with([
    'Safari page' => ['https://example.com/article?a=1&b=2', 'https://example.com/article?a=1&b=2', ItemKind::Article],
    'YouTube share link' => ['https://youtu.be/dQw4w9WgXcQ?si=abc&t=42', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', ItemKind::Video],
]);

it('reuses the saved item when a link is shared again', function () {
    $this->user->forceFill(['shortcut_token_hash' => hash('sha256', 'shortcut-key')])->save();

    foreach (['https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'] as $url) {
        $this->withToken('shortcut-key')->postJson('/api/shortcuts/save', ['url' => $url])->assertOk();
    }

    expect($this->user->items()->count())->toBe(1);
});

it('requires a shortcut key even with a valid browser session', function () {
    $this->actingAs($this->user)->postJson('/api/shortcuts/save', [
        'url' => 'https://example.com/article',
        'token' => $this->user->bookmarkletToken(),
    ])->assertUnauthorized();

    $this->withToken($this->user->bookmarkletToken())->postJson('/api/shortcuts/save', [
        'url' => 'https://example.com/article',
    ])->assertUnauthorized();

    expect(Item::query()->count())->toBe(0);
});

it('stops accepting a key if the account can no longer sign in', function () {
    $this->user->forceFill(['shortcut_token_hash' => hash('sha256', 'shortcut-key')])->save();
    config(['fortify.login_allowed_emails' => '']);

    $this->withToken('shortcut-key')->postJson('/api/shortcuts/save', [
        'url' => 'https://example.com/article',
    ])->assertUnauthorized();

    expect(Item::query()->count())->toBe(0);
});

it('rejects invalid link input without saving or fetching it', function (mixed $url) {
    $this->user->forceFill(['shortcut_token_hash' => hash('sha256', 'shortcut-key')])->save();

    $this->withToken('shortcut-key')->postJson('/api/shortcuts/save', [
        'url' => $url,
    ])->assertUnprocessable()->assertJsonValidationErrors('url');

    expect(Item::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'unsupported scheme' => 'file:///etc/passwd',
    'missing link' => null,
    'array' => [['https://example.com']],
]);

it('issues a key once, replaces it, and revokes it from profile settings', function () {
    $this->actingAs($this->user)->post('/settings/shortcut-token')->assertRedirectToRoute('profile.edit');
    $settings = $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('hasShortcutToken', true)
        ->missing('auth.user.shortcut_token_hash')
        ->hasFlash('shortcutToken'));
    $token = $settings->inertiaPage()['flash']['shortcutToken'];

    expect($this->user->fresh()->shortcut_token_hash)->toBe(hash('sha256', $token));

    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->missingFlash('shortcutToken'));

    $this->post('/settings/shortcut-token')->assertRedirectToRoute('profile.edit');
    $replacement = $this->get(route('profile.edit'))->inertiaPage()['flash']['shortcutToken'];

    $this->withToken($token)->postJson('/api/shortcuts/save', ['url' => 'https://example.com'])->assertUnauthorized();
    $this->withToken($replacement)->postJson('/api/shortcuts/save', ['url' => 'https://example.com'])->assertOk();

    $this->delete('/settings/shortcut-token')->assertRedirectToRoute('profile.edit');
    $this->withToken($replacement)->postJson('/api/shortcuts/save', ['url' => 'https://example.org'])->assertUnauthorized();
    expect($this->user->fresh()->shortcut_token_hash)->toBeNull();
});

it('requires a browser login to change the shortcut key', function () {
    $this->post('/settings/shortcut-token')->assertRedirectToRoute('login');
    $this->delete('/settings/shortcut-token')->assertRedirectToRoute('login');

    expect($this->user->fresh()->shortcut_token_hash)->toBeNull();
});

it('offers the signed shortcut as a download from profile settings', function () {
    $this->actingAs($this->user)->get('/settings/shortcut')
        ->assertDownload('Save to Slipbox.shortcut')
        ->assertHeader('Content-Type', 'application/octet-stream');
});
