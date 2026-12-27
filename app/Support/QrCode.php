<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

final class QrCode
{
    /** An SVG for the src of an image. The quiet zone around it is part of the picture, so it scans on any background. */
    public static function dataUri(string $text, int $size = 320): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode((new Writer(new ImageRenderer(new RendererStyle($size, 4), new SvgImageBackEnd)))->writeString($text));
    }
}
