<?php

namespace App\Http\Controllers;

use App\Services\Auth\PortalAuthentication;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BrandingLogoController extends Controller
{
    public function __invoke(
        PortalAuthentication $authentication
    ): BinaryFileResponse {
        $school = $authentication->school();

        $path = $school->logo_path;

        abort_unless(
            is_string($path)
                && str_starts_with(
                    $path,
                    'school-branding/'.$school->id.'/'
                ),
            404
        );

        $extension = strtolower(
            pathinfo($path, PATHINFO_EXTENSION)
        );

        $contentTypes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ];

        abort_unless(
            isset($contentTypes[$extension]),
            404
        );

        $disk = Storage::disk('local');

        abort_unless($disk->exists($path), 404);

        return response()->file(
            $disk->path($path),
            [
                'Content-Type' => $contentTypes[$extension],
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store',
            ]
        );
    }
}