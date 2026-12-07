<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ShortcutController extends Controller
{
    public function download(): BinaryFileResponse
    {
        return response()->download(resource_path('Save to Slipbox.shortcut'), headers: [
            'Content-Type' => 'application/octet-stream',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $token = bin2hex(random_bytes(32));

        $request->user()->forceFill(['shortcut_token_hash' => hash('sha256', $token)])->save();

        Inertia::flash('shortcutToken', $token);

        return to_route('profile.edit');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['shortcut_token_hash' => null])->save();

        return to_route('profile.edit');
    }
}
