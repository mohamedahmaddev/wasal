<?php

namespace App\Http\Controllers;

use App\Models\User;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Response;

/** A scannable code for a profile link, drawn as SVG so it needs no image library. */
class ProfileQrController extends Controller
{
    public function show(User $user): Response
    {
        $style = new RendererStyle(320, 2, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(17, 24, 39)));
        $svg = (new Writer(new ImageRenderer($style, new SvgImageBackEnd())))
            ->writeString(route('profile.show', $user));

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
