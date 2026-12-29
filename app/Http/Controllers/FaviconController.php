<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateFaviconRequest;
use App\Services\FaviconGenerator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FaviconController extends Controller
{
    public function store(GenerateFaviconRequest $request, FaviconGenerator $generator): BinaryFileResponse
    {
        $domain = $request->validated('domain');

        $result = $generator->generate(
            $request->file('logo')->get(),
            parse_url($domain, PHP_URL_HOST),
            $domain,
        );

        return response()->download($result['path'], 'favicons.zip', [
            'Cache-Control' => 'no-store',
            'X-Preview-Theme' => $result['previewTheme'],
        ])
            ->deleteFileAfterSend(true);
    }
}
