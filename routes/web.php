<?php

use App\Http\Controllers\FeedController;
use App\Http\Controllers\FeedItemsActionController;
use App\Http\Controllers\HighlightController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemTranscriptController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\LiteratureController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\NoteIndexController;
use App\Http\Controllers\NoteLinkController;
use App\Http\Controllers\NoteSearchController;
use App\Http\Controllers\NoteThreadController;
use App\Http\Controllers\ProjectActionController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectMaterialController;
use App\Http\Controllers\SaveController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', HomeController::class)->name('dashboard');
    Route::get('library', LibraryController::class)->name('library');
    Route::inertia('quick-thought', 'QuickThought')->name('quick-thought');

    Route::post('items', [ItemController::class, 'store'])->name('items.store');
    Route::get('items/{item}', [ItemController::class, 'show'])->name('items.show');
    Route::patch('items/{item}', [ItemController::class, 'update'])->name('items.update');
    Route::delete('items/{item}', [ItemController::class, 'destroy'])->withTrashed()->name('items.destroy');
    Route::put('items/{item}/transcript', [ItemTranscriptController::class, 'update'])->name('items.transcript.update');
    Route::post('items/{item}/transcript/fetch', [ItemTranscriptController::class, 'fetch'])->name('items.transcript.fetch');

    Route::post('items/{item}/highlights', [HighlightController::class, 'store'])->name('highlights.store');
    Route::patch('highlights/{highlight}', [HighlightController::class, 'update'])->name('highlights.update');
    Route::delete('highlights/{highlight}', [HighlightController::class, 'destroy'])->name('highlights.destroy');
    Route::post('highlights/{highlight}/literature', [LiteratureController::class, 'store'])->name('highlights.literature.store');

    Route::get('feeds', [FeedController::class, 'index'])->name('feeds.index');
    Route::post('feeds', [FeedController::class, 'store'])->name('feeds.store');
    Route::post('feeds/refresh-all', [FeedController::class, 'refreshAll'])->name('feeds.refresh-all');
    Route::get('feeds/{feed}', [FeedController::class, 'show'])->name('feeds.show');
    Route::post('feeds/{feed}/refresh', [FeedController::class, 'refresh'])->name('feeds.refresh');
    Route::delete('feeds/{feed}', [FeedController::class, 'destroy'])->name('feeds.destroy');
    Route::post('feeds/{feed}/items/action', FeedItemsActionController::class)->name('feeds.items.action');

    Route::get('notes/inbox', [InboxController::class, 'index'])->name('notes.inbox');
    Route::post('notes/fleeting', [InboxController::class, 'store'])->name('notes.fleeting.store');
    Route::delete('notes/fleeting/{note}', [InboxController::class, 'destroy'])->name('notes.fleeting.destroy');
    Route::post('notes/fleeting/{note}/develop', [InboxController::class, 'develop'])->name('notes.fleeting.develop');
    Route::patch('notes/fleeting/{note}/later', [InboxController::class, 'later'])->name('notes.fleeting.later');
    Route::patch('notes/fleeting/{note}/restore', [InboxController::class, 'restore'])->name('notes.fleeting.restore');
    Route::post('notes/fleeting/{note}/task', [InboxController::class, 'task'])->name('notes.fleeting.task');
    Route::get('notes/search', NoteSearchController::class)->name('notes.search');
    Route::get('notes/literature', [LiteratureController::class, 'index'])->name('notes.literature.index');
    Route::patch('notes/literature/{note}', [LiteratureController::class, 'update'])->name('notes.literature.update');
    Route::delete('notes/literature/{note}', [LiteratureController::class, 'destroy'])->name('notes.literature.destroy');
    Route::delete('notes/literature/{note}/references/{reference}', [LiteratureController::class, 'destroyReference'])->name('notes.literature.references.destroy');
    Route::post('notes/literature/{note}/develop', [NoteController::class, 'developLiterature'])->name('notes.literature.develop');
    Route::get('notes/index', [NoteIndexController::class, 'index'])->name('notes.keywords.index');
    Route::post('notes/index', [NoteIndexController::class, 'store'])->name('notes.keywords.store');
    Route::delete('notes/index/{entry}', [NoteIndexController::class, 'destroy'])->name('notes.keywords.destroy');
    Route::delete('notes/links/{link}', [NoteLinkController::class, 'destroy'])->name('notes.links.destroy');
    Route::get('notes', [NoteController::class, 'index'])->name('notes.index');
    Route::post('notes', [NoteController::class, 'store'])->name('notes.store');
    Route::get('notes/{note}', [NoteController::class, 'show'])->name('notes.show');
    Route::patch('notes/{note}', [NoteController::class, 'update'])->name('notes.update');
    Route::delete('notes/{note}', [NoteController::class, 'destroy'])->name('notes.destroy');
    Route::post('notes/{note}/file', [NoteController::class, 'file'])->name('notes.file');
    Route::delete('notes/{note}/references/{reference}', [NoteController::class, 'destroyReference'])->name('notes.references.destroy');
    Route::post('notes/{note}/links', [NoteLinkController::class, 'store'])->name('notes.links.store');
    Route::post('notes/{note}/threads', [NoteThreadController::class, 'store'])->name('notes.threads.store');
    Route::patch('notes/{note}/nudges', [NoteThreadController::class, 'nudges'])->name('notes.nudges');
    Route::post('notes/threads/{thread}/reply', [NoteThreadController::class, 'reply'])->name('notes.threads.reply');
    Route::post('notes/threads/{thread}/resolve', [NoteThreadController::class, 'resolve'])->name('notes.threads.resolve');

    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::post('projects/{project}/actions', [ProjectActionController::class, 'store'])->name('projects.actions.store');
    Route::patch('projects/{project}/actions/reorder', [ProjectActionController::class, 'reorder'])->name('projects.actions.reorder');
    Route::patch('projects/{project}/actions/{action}', [ProjectActionController::class, 'update'])->name('projects.actions.update');
    Route::delete('projects/{project}/actions/{action}', [ProjectActionController::class, 'destroy'])->name('projects.actions.destroy');
    Route::post('projects/{project}/materials', [ProjectMaterialController::class, 'store'])->name('projects.materials.store');
    Route::delete('projects/{project}/materials/{material}', [ProjectMaterialController::class, 'destroy'])->name('projects.materials.destroy');

    Route::get('save', [SaveController::class, 'create'])->name('save');
    Route::get('save/{item}', [SaveController::class, 'show'])->name('save.done');
});

require __DIR__.'/settings.php';
