<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\StatusPage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

final class PublicStatusPageLogoController extends Controller
{
    public function __invoke(Request $request, string $statusPage): Response
    {
        $page = StatusPage::query()->whereKey($statusPage)->where('is_public', true)->firstOrFail();
        abort_unless(is_string($page->logo_path) && preg_match('/^status-page-logos\/[0-9A-HJKMNP-TV-Z]{26}\.(png|jpg|webp)$/', $page->logo_path) === 1, 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($page->logo_path), 404);
        $contents = (string) $disk->get($page->logo_path);
        $extension = pathinfo($page->logo_path, PATHINFO_EXTENSION);
        $etag = '"'.hash('sha256', $contents).'"';

        $response = response($contents, 200, [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][$extension],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600',
            'ETag' => $etag,
        ]);

        // Turns the response into a 304 when the browser already has this version.
        $response->isNotModified($request);

        return $response;
    }
}
