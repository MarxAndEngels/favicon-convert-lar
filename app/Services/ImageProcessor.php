<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class ImageProcessor
{
    private const FORMATS = [
        'image/jpeg' => ['JPEG', 'jpg'],
        'image/png' => ['PNG', 'png'],
        'image/webp' => ['WEBP', 'webp'],
        'image/gif' => ['GIF', 'gif'],
        'image/avif' => ['AVIF', 'avif'],
        'image/heic' => ['HEIC', 'heic'],
        'image/heif' => ['HEIC', 'heif'],
        'image/heic-sequence' => ['HEIC', 'heic'],
        'image/heif-sequence' => ['HEIC', 'heif'],
        'image/tiff' => ['TIFF', 'tiff'],
        'image/bmp' => ['BMP', 'bmp'],
        'image/x-ms-bmp' => ['BMP', 'bmp'],
        'image/x-icon' => ['ICO', 'ico'],
        'image/vnd.microsoft.icon' => ['ICO', 'ico'],
        'image/svg+xml' => ['SVG', 'svg'],
    ];

    /**
     * @return array{path: string, name: string, mime: string, extension: string}
     */
    public function process(UploadedFile $file, string $tool, int $quality): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        $format = self::FORMATS[$mime] ?? null;

        if ($format === null) {
            $this->invalid('Неподдерживаемый формат изображения.');
        }

        [$coder, $extension] = $format;

        if (($tool === 'png-to-webp' && $coder !== 'PNG') || ($tool === 'jpg-to-webp' && $coder !== 'JPEG')) {
            $this->invalid($tool === 'png-to-webp' ? 'Выберите изображение PNG.' : 'Выберите изображение JPG или JPEG.');
        }

        $compress = $tool === 'compress-images';
        $input = $file->getPathname();
        $output = tempnam(sys_get_temp_dir(), 'ri-image-');

        if ($output === false) {
            throw new RuntimeException('Unable to allocate image output.');
        }

        try {
            if ($coder === 'SVG') {
                $this->compressSvg($input, $output);
            } elseif ($coder === 'PNG' && $this->isAnimatedPng($input)) {
                if (! $compress) {
                    $this->invalid('Анимированный PNG не поддерживается при преобразовании в WebP.');
                }

                $this->inspect($coder, $input);
                copy($input, $output);
            } else {
                $frames = $this->inspect($coder, $input);
                $outputCoder = $compress ? $coder : 'WEBP';
                $this->convert($coder, $outputCoder, $input, $output, $quality, $frames);

                if ($compress && $outputCoder === 'PNG' && $quality < 100) {
                    $this->quantizePng($output, $quality);
                }

                clearstatcache(true, $output);

                if (! is_file($output) || filesize($output) === 0) {
                    $this->invalid('Не удалось создать изображение.');
                }

                if ($this->inspect($outputCoder, $output) !== $frames) {
                    if (! $compress) {
                        $this->invalid('Не удалось сохранить все кадры изображения.');
                    }

                    copy($input, $output);
                }
            }

            clearstatcache(true, $output);

            if ($compress && filesize($output) >= $file->getSize()) {
                copy($input, $output);
            }

            clearstatcache(true, $output);

            if (! $compress) {
                $extension = 'webp';
                $mime = 'image/webp';
            }

            $originalExtension = strtolower($file->getClientOriginalExtension());

            if ($compress && in_array($originalExtension, ['jpeg', 'tif'], true)
                && (($coder === 'JPEG' && $originalExtension === 'jpeg') || ($coder === 'TIFF' && $originalExtension === 'tif'))) {
                $extension = $originalExtension;
            }

            $basename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $basename = mb_substr(preg_replace('/[\/\\\\\x00-\x1f\x7f]+/u', '_', $basename) ?: 'image', 0, 100);

            return [
                'path' => $output,
                'name' => $basename.'.'.$extension,
                'mime' => $mime,
                'extension' => $extension,
            ];
        } catch (\Throwable $exception) {
            @unlink($output);
            throw $exception;
        } finally {
            foreach (glob($output.'-*') ?: [] as $extra) {
                @unlink($extra);
            }
        }
    }

    private function inspect(string $coder, string $path): int
    {
        $process = $this->run(['identify', '-ping', '-format', "%w %h\n", $coder.':'.$path], 10);
        $lines = preg_split('/\R/', trim($process->getOutput()), -1, PREG_SPLIT_NO_EMPTY);

        if (! $process->isSuccessful() || count($lines) === 0 || count($lines) > 120) {
            $this->invalid('Изображение повреждено, имеет слишком много кадров или не поддерживается.');
        }

        $pixels = 0;

        foreach ($lines as $line) {
            if (! preg_match('/^(\d+) (\d+)$/', $line, $size)) {
                $this->invalid('Не удалось определить размеры изображения.');
            }

            $width = (int) $size[1];
            $height = (int) $size[2];
            $pixels += $width * $height;

            if ($width > 10000 || $height > 10000 || $width * $height > 40_000_000 || $pixels > 100_000_000) {
                $this->invalid('Изображение слишком большое: максимум 40 мегапикселей на кадр и 100 мегапикселей суммарно.');
            }
        }

        return count($lines);
    }

    private function convert(string $inputCoder, string $outputCoder, string $input, string $output, int $quality, int $frames): void
    {
        $command = ['convert', $inputCoder.':'.$input];

        if ($frames > 1 && in_array($inputCoder, ['GIF', 'WEBP'], true)) {
            $command[] = '-coalesce';
        }

        array_push($command, '-auto-orient', '+profile', 'exif', '+profile', 'iptc', '+profile', 'xmp');

        $options = match ($outputCoder) {
            'JPEG' => ['-interlace', 'Plane', '-quality', (string) $quality],
            'WEBP' => ['-define', 'webp:alpha-quality=100', '-define', 'webp:method=5', '-define', 'webp:lossless='.($quality === 100 ? 'true' : 'false'), '-quality', (string) $quality],
            'PNG' => ['-define', 'png:compression-level=9', '-define', 'png:compression-filter=5', '-quality', '95'],
            'GIF' => $frames > 1 ? ['-layers', 'Optimize'] : [],
            'TIFF' => ['-compress', 'Zip'],
            'AVIF', 'HEIC' => ['-quality', (string) $quality],
            default => [],
        };

        $command = [...$command, ...$options, $outputCoder.':'.$output];
        $process = $this->run($command, 30);

        if (! $process->isSuccessful()) {
            $this->invalid('Не удалось обработать изображение. Попробуйте уменьшить его размер.');
        }
    }

    private function quantizePng(string $path, int $quality): void
    {
        $quantized = $path.'-quantized';
        $range = max(0, $quality - 20).'-'.$quality;
        $process = $this->run(['pngquant', '--quality='.$range, '--speed=4', '--skip-if-larger', '--force', '--output', $quantized, '--', $path], 20);

        if ($process->isSuccessful() && is_file($quantized) && filesize($quantized) < filesize($path)) {
            rename($quantized, $path);
        }
    }

    private function compressSvg(string $input, string $output): void
    {
        $document = new DOMDocument;
        $svg = file_get_contents($input);

        if (stripos($svg, '<!DOCTYPE') !== false
            || ! @$document->loadXML($svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->doctype !== null
            || $document->documentElement?->localName !== 'svg'
            || $document->documentElement?->namespaceURI !== 'http://www.w3.org/2000/svg') {
            $this->invalid('Файл содержит некорректный SVG.');
        }

        $xpath = new DOMXPath($document);

        foreach ($xpath->query('//comment()') as $comment) {
            if (! preg_match('/copyright|licen[cs]e/i', $comment->textContent)) {
                $comment->parentNode->removeChild($comment);
            }
        }

        $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');
        $whitespace = '//text()[normalize-space(.)="" and not(ancestor::*[@xml:space="preserve"]) and (parent::svg:svg or parent::svg:g or parent::svg:defs or parent::svg:symbol or parent::svg:clipPath or parent::svg:mask or parent::svg:pattern or parent::svg:marker or parent::svg:linearGradient or parent::svg:radialGradient or parent::svg:filter)]';

        foreach ($xpath->query($whitespace) as $node) {
            $node->parentNode->removeChild($node);
        }

        $content = $document->saveXML();

        if ($content === false || strlen($content) >= strlen($svg)) {
            $content = $svg;
        }

        file_put_contents($output, $content);
    }

    private function isAnimatedPng(string $path): bool
    {
        $file = fopen($path, 'rb');
        fseek($file, 8);

        try {
            while (strlen($header = fread($file, 8)) === 8) {
                $chunk = unpack('Nlength/a4type', $header);

                if ($chunk['type'] === 'acTL') {
                    return true;
                }

                if ($chunk['type'] === 'IDAT' || $chunk['type'] === 'IEND' || fseek($file, $chunk['length'] + 4, SEEK_CUR) !== 0) {
                    return false;
                }
            }
        } finally {
            fclose($file);
        }

        return false;
    }

    private function run(array $command, int $timeout): Process
    {
        $process = new Process($command);
        $process->setTimeout($timeout);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            $this->invalid('Обработка изображения заняла слишком много времени.');
        }

        return $process;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['image' => $message]);
    }
}
