<?php

namespace App\Http\Controllers;

use App\Services\GiteaAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class GiteaAccessController extends Controller
{
    public function show(Request $request, GiteaAccess $access): Response|RedirectResponse
    {
        if ($access->publicIndexAvailable()) {
            return redirect()->route('gitea.show');
        }
        abort_unless($access->privateAccessAvailable(), 404);
        if ($access->authorized($request)) {
            return redirect()->route('gitea.show');
        }

        return response()->view('gitea-login', ['tool' => 'gitea'])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, GiteaAccess $access): RedirectResponse
    {
        abort_unless($access->privateAccessAvailable(), 404);
        $data = $request->validate(['password' => ['required', 'string', 'max:512']]);
        if (! $access->attempt($request, $data['password'])) {
            return back()->withErrors(['password' => 'Неверный пароль.']);
        }

        return redirect()->route('gitea.show');
    }

    public function destroy(Request $request, GiteaAccess $access): RedirectResponse
    {
        $access->logout($request);

        return redirect()->route('gitea.login');
    }
}
