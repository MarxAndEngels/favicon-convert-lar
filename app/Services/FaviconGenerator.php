<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use GdImage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use ZipArchive;

class FaviconGenerator
{
    private const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

    private const DARK_PREVIEW_BACKGROUND = 0x161824;

    private const PNG_SIZES = [
        'apple-touch-icon-120x120-precomposed.png' => 120,
        'apple-touch-icon-120x120.png' => 120,
        'apple-touch-icon-512x512.png' => 512,
        'apple-touch-icon.png' => 180,
        'google-touch-icon.png' => 512,
    ];

    /** @return array{path: string, previewTheme: string} */
    public function generate(string $svg, string $name, string $domain): array
    {
        [$document, $viewBox] = $this->parseSvg($svg);
        $source = $this->render($document, $viewBox);

        $files = [];
        foreach (self::PNG_SIZES as $filename => $size) {
            $files[$filename] = $this->png($this->fit($source, $size, $size));
        }

        foreach ([192, 512] as $size) {
            $files["maskable_icon_{$size}.png"] = $this->png(
                $this->fit($source, $size, $size, (int) floor($size * 0.56), (int) floor($size * 0.56), 0xFFFFFF)
            );
        }

        $previewLogo = $this->visibleContent($source);
        $darkPreview = $this->needsDarkBackground($previewLogo);
        $previewBackground = $darkPreview ? self::DARK_PREVIEW_BACKGROUND : 0xFFFFFF;
        $files['preview.png'] = $this->png($this->fit($previewLogo, 1200, 630, 660, 260, $previewBackground));
        $files['favicon.ico'] = $this->ico($source);
        $files['favicon.svg'] = $this->squareSvg($document, $viewBox, true);
        $files['mask-icon.svg'] = $this->squareSvg($document, $viewBox, false);
        $files['manifest.json'] = json_encode([
            'name' => $name,
            'icons' => [
                ['src' => 'google-touch-icon.png', 'sizes' => '512x512'],
                ['src' => 'maskable_icon_192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => 'maskable_icon_512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'start_url' => $domain,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";

        return [
            'path' => $this->archive($files),
            'previewTheme' => $darkPreview ? 'dark' : 'light',
        ];
    }

    private function parseSvg(string $svg): array
    {
        $document = new DOMDocument;

        if (stripos($svg, '<!DOCTYPE') !== false
            || ! @$document->loadXML($svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->doctype !== null
            || ! $document->documentElement instanceof DOMElement
            || $document->documentElement->localName !== 'svg'
            || $document->documentElement->namespaceURI !== self::SVG_NAMESPACE) {
            $this->invalid('Файл должен содержать корректный SVG.');
        }

        $xpath = new DOMXPath($document);

        if ($xpath->query('//processing-instruction()')->length > 0) {
            $this->invalid('SVG содержит неподдерживаемые инструкции.');
        }

        foreach ($xpath->query('//*') as $element) {
            if ($element->namespaceURI !== self::SVG_NAMESPACE
                || in_array(strtolower($element->localName), ['script', 'foreignobject', 'iframe', 'object', 'embed', 'animate', 'animatemotion', 'animatetransform', 'set', 'discard'], true)) {
                $this->invalid('SVG содержит неподдерживаемые или небезопасные элементы.');
            }

            foreach ($element->attributes as $attribute) {
                $attributeName = strtolower($attribute->localName);
                $value = trim($attribute->value);

                if (str_starts_with($attributeName, 'on')
                    || ($attributeName === 'href' && ! str_starts_with($value, '#') && ! preg_match('~^data:image/(png|jpeg|webp);base64,[a-z0-9+/=\s]+$~iD', $value))
                    || $attributeName === 'base'
                    || $this->hasExternalCss($value)) {
                    $this->invalid('SVG должен быть автономным и не содержать внешних ссылок или скриптов.');
                }
            }

            if ($element->localName === 'style' && $this->hasExternalCss($element->textContent)) {
                $this->invalid('SVG содержит внешние ресурсы в стилях.');
            }
        }

        $root = $document->documentElement;
        $viewBox = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox')), -1, PREG_SPLIT_NO_EMPTY);

        if (count($viewBox) !== 4) {
            $viewBox = [0, 0, $this->length($root->getAttribute('width')), $this->length($root->getAttribute('height'))];
        }

        foreach ($viewBox as $value) {
            if (! is_numeric($value) || ! is_finite((float) $value)) {
                $this->invalid('Укажите размеры или корректный viewBox в SVG.');
            }
        }

        $viewBox = array_map('floatval', $viewBox);

        if ($viewBox[2] <= 0 || $viewBox[3] <= 0) {
            $this->invalid('SVG имеет некорректные размеры.');
        }

        return [$document, $viewBox];
    }

    private function hasExternalCss(string $value): bool
    {
        if (preg_match('/@import|javascript\s*:|expression\s*\(|\\\\/i', $value)) {
            return true;
        }

        if (preg_match_all('/url\s*\(\s*([^)]*)\)/i', $value, $matches)) {
            foreach ($matches[1] as $target) {
                if (! str_starts_with(trim($target, " \t\r\n\"'"), '#')) {
                    return true;
                }
            }
        }

        return false;
    }

    private function length(string $value): float
    {
        if (preg_match('/^\s*([0-9]+(?:\.[0-9]+)?)(px|pt|pc|mm|cm|in)?\s*$/i', $value, $matches)) {
            return (float) $matches[1] * (['pt' => 96 / 72, 'pc' => 16, 'mm' => 96 / 25.4, 'cm' => 96 / 2.54, 'in' => 96][strtolower($matches[2] ?? '')] ?? 1);
        }

        return 0;
    }

    private function render(DOMDocument $document, array $viewBox): GdImage
    {
        $raster = clone $document;
        $root = $raster->documentElement;
        $scale = 1200 / max($viewBox[2], $viewBox[3]);
        $width = max(1, (int) round($viewBox[2] * $scale));
        $height = max(1, (int) round($viewBox[3] * $scale));
        $root->setAttribute('viewBox', implode(' ', $viewBox));
        $root->setAttribute('width', (string) $width);
        $root->setAttribute('height', (string) $height);
        $root->setAttribute('preserveAspectRatio', 'xMidYMid meet');

        $process = new Process(['rsvg-convert', '--format=png', '--width='.$width, '--height='.$height]);
        $process->setInput($raster->saveXML());
        $process->setTimeout(12);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            $this->invalid('SVG слишком сложный для обработки.');
        }

        if (! $process->isSuccessful() || ! ($image = @imagecreatefromstring($process->getOutput()))) {
            $this->invalid('Не удалось преобразовать SVG. Проверьте содержимое файла.');
        }

        return $image;
    }

    private function fit(GdImage $source, int $width, int $height, ?int $maxWidth = null, ?int $maxHeight = null, ?int $background = null): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, $background === null
            ? imagecolorallocatealpha($canvas, 0, 0, 0, 127)
            : imagecolorallocate($canvas, ($background >> 16) & 255, ($background >> 8) & 255, $background & 255));
        imagealphablending($canvas, $background !== null);

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(($maxWidth ?? $width) / $sourceWidth, ($maxHeight ?? $height) / $sourceHeight);
        $targetWidth = max(1, (int) round($sourceWidth * $scale));
        $targetHeight = max(1, (int) round($sourceHeight * $scale));

        imagecopyresampled(
            $canvas, $source,
            (int) floor(($width - $targetWidth) / 2), (int) floor(($height - $targetHeight) / 2),
            0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight
        );

        return $canvas;
    }

    private function needsDarkBackground(GdImage $logo): bool
    {
        $sample = $this->fit($logo, 96, 96);
        $visibleWeight = 0.0;
        $lightWeight = 0.0;
        $darkWeight = 0.0;

        for ($y = 0; $y < 96; $y++) {
            for ($x = 0; $x < 96; $x++) {
                $pixel = imagecolorat($sample, $x, $y);
                $opacity = 1 - (($pixel >> 24) & 127) / 127;

                if ($opacity < 0.1) {
                    continue;
                }

                $luminance = 0.2126 * $this->linearColor(($pixel >> 16) & 255)
                    + 0.7152 * $this->linearColor(($pixel >> 8) & 255)
                    + 0.0722 * $this->linearColor($pixel & 255);

                $visibleWeight += $opacity;

                if ($luminance > 0.30) {
                    $lightWeight += $opacity;
                } elseif ($luminance < 0.14) {
                    $darkWeight += $opacity;
                }
            }
        }

        return $lightWeight > $visibleWeight * 0.25 && $lightWeight > $darkWeight * 1.15;
    }

    private function linearColor(int $channel): float
    {
        $value = $channel / 255;

        return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    }

    private function visibleContent(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $left = $width;
        $top = $height;
        $right = -1;
        $bottom = -1;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ((imagecolorat($source, $x, $y) >> 24 & 127) < 127) {
                    $left = min($left, $x);
                    $top = min($top, $y);
                    $right = max($right, $x);
                    $bottom = max($bottom, $y);
                }
            }
        }

        if ($right < 0) {
            $this->invalid('SVG не содержит видимого изображения.');
        }

        $cropped = imagecrop($source, [
            'x' => $left,
            'y' => $top,
            'width' => $right - $left + 1,
            'height' => $bottom - $top + 1,
        ]);

        if ($cropped === false) {
            throw new RuntimeException('Unable to crop preview.');
        }

        return $cropped;
    }

    private function png(GdImage $image): string
    {
        ob_start();
        imagepng($image, null, 6);

        return ob_get_clean();
    }

    private function ico(GdImage $source): string
    {
        $sizes = [32, 64];
        $header = pack('vvv', 0, 1, count($sizes));
        $offset = 6 + 16 * count($sizes);
        $images = '';

        foreach ($sizes as $size) {
            $image = $this->png($this->fit($source, $size, $size));
            $header .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($image), $offset);
            $offset += strlen($image);
            $images .= $image;
        }

        return $header.$images;
    }

    private function squareSvg(DOMDocument $document, array $viewBox, bool $dark): string
    {
        $copy = clone $document;
        $root = $copy->documentElement;
        $root->setAttribute('viewBox', implode(' ', $viewBox));
        $root->setAttribute('width', '512');
        $root->setAttribute('height', '512');
        $root->setAttribute('preserveAspectRatio', 'xMidYMid meet');

        $shapes = 'path,rect,circle,ellipse,polygon,polyline,text,use';
        $fill = implode(',', array_map(fn (string $shape): string => $shape.':not([fill="none"])', explode(',', $shapes)));
        $stroke = '[stroke]:not([stroke="none"])';
        $color = $dark ? '#fff' : '#000';
        $css = $fill.'{fill:'.$color.' !important}'.$stroke.'{stroke:'.$color.' !important}';
        $style = $copy->createElementNS(self::SVG_NAMESPACE, 'style');
        $style->appendChild($copy->createTextNode($dark ? '@media (prefers-color-scheme:dark){:root{filter:brightness(0) invert(1) !important}}' : $css));
        $root->appendChild($style);

        return $copy->saveXML($root);
    }

    private function archive(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'favicon-');

        if ($path === false) {
            throw new RuntimeException('Unable to allocate archive.');
        }

        $zip = new ZipArchive;

        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to open archive.');
            }

            foreach ($files as $filename => $content) {
                if (! $zip->addFromString($filename, $content)) {
                    throw new RuntimeException('Unable to add archive entry.');
                }
            }

            if (! $zip->close()) {
                throw new RuntimeException('Unable to save archive.');
            }

            return $path;
        } catch (\Throwable $exception) {
            @unlink($path);
            throw $exception;
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['logo' => $message]);
    }
}
