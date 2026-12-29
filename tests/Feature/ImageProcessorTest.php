<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ImageProcessorTest extends TestCase
{
    public function test_png_to_webp_preserves_size_and_transparency(): void
    {
        $image = imagecreatetruecolor(300, 180);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 60, 30, 240, 150, imagecolorallocate($image, 200, 80, 40));

        ob_start();
        imagepng($image);
        $content = ob_get_clean();

        $response = $this->postJson(route('images.store', 'png-to-webp'), [
            'image' => UploadedFile::fake()->createWithContent('logo.png', $content),
            'quality' => 80,
        ]);

        $response->assertOk()->assertDownload('logo.webp')->assertHeader('Content-Type', 'image/webp');
        $path = $response->baseResponse->getFile()->getPathname();

        try {
            $result = imagecreatefromwebp($path);
            $this->assertSame([300, 180], [imagesx($result), imagesy($result)]);
            $this->assertSame(127, (imagecolorat($result, 0, 0) >> 24) & 127);
            $this->assertSame(0, (imagecolorat($result, 150, 90) >> 24) & 127);
        } finally {
            unlink($path);
        }
    }

    public function test_jpeg_to_webp_preserves_dimensions(): void
    {
        $content = $this->imageContent('jpeg');

        $response = $this->postJson(route('images.store', 'jpg-to-webp'), [
            'image' => UploadedFile::fake()->createWithContent('photo.jpg', $content),
            'quality' => 80,
        ]);

        $response->assertOk()->assertDownload('photo.webp');
        $path = $response->baseResponse->getFile()->getPathname();
        try {
            $dimensions = getimagesize($path);
            $this->assertSame([320, 200], array_slice($dimensions, 0, 2));
            $this->assertSame('image/webp', $dimensions['mime']);
        } finally {
            unlink($path);
        }
    }

    #[DataProvider('formats')]
    public function test_compression_retains_format_and_does_not_increase_size(string $format, string $extension, string $mime): void
    {
        $command = new Process(['convert', 'PNG:-', $format.':-']);
        $command->setInput($this->imageContent('png'));
        $command->mustRun();
        $content = $command->getOutput();

        $response = $this->postJson(route('images.store', 'compress-images'), [
            'image' => UploadedFile::fake()->createWithContent('image.'.$extension, $content),
            'quality' => 65,
        ]);

        $response->assertOk()->assertDownload('image.'.$extension);
        $path = $response->baseResponse->getFile()->getPathname();

        try {
            $this->assertLessThanOrEqual(strlen($content), filesize($path));
            $this->assertSame($mime, (new \finfo(FILEINFO_MIME_TYPE))->file($path));
        } finally {
            unlink($path);
        }
    }

    public static function formats(): array
    {
        return [
            'JPEG' => ['JPEG', 'jpg', 'image/jpeg'],
            'PNG' => ['PNG', 'png', 'image/png'],
            'WebP' => ['WEBP', 'webp', 'image/webp'],
            'GIF' => ['GIF', 'gif', 'image/gif'],
            'AVIF' => ['AVIF', 'avif', 'image/avif'],
            'HEIC' => ['HEIC', 'heic', 'image/heic'],
            'TIFF' => ['TIFF', 'tiff', 'image/tiff'],
            'BMP' => ['BMP', 'bmp', 'image/bmp'],
            'ICO' => ['ICO', 'ico', 'image/vnd.microsoft.icon'],
        ];
    }

    public function test_uncompressed_png_is_reduced_without_changing_dimensions(): void
    {
        $content = $this->imageContent('png');
        $response = $this->postJson(route('images.store', 'compress-images'), [
            'image' => UploadedFile::fake()->createWithContent('large.png', $content),
            'quality' => 80,
        ]);

        $response->assertOk()->assertDownload('large.png');
        $path = $response->baseResponse->getFile()->getPathname();

        try {
            $this->assertLessThan(strlen($content) / 2, filesize($path));
            $this->assertSame([320, 200], array_slice(getimagesize($path), 0, 2));
        } finally {
            unlink($path);
        }
    }

    public function test_gif_animation_keeps_all_frames(): void
    {
        $input = tempnam(sys_get_temp_dir(), 'gif-test-');
        file_put_contents($input, $this->imageContent('png'));

        try {
            $process = new Process(['convert', '-delay', '12', 'PNG:'.$input, '-delay', '24', 'PNG:'.$input, '-negate', '-loop', '0', 'GIF:-']);
            $process->mustRun();
            $content = $process->getOutput();

            $response = $this->postJson(route('images.store', 'compress-images'), [
                'image' => UploadedFile::fake()->createWithContent('animated.gif', $content),
                'quality' => 80,
            ]);
            $response->assertOk()->assertDownload('animated.gif');
            $path = $response->baseResponse->getFile()->getPathname();

            try {
                $inspect = new Process(['identify', '-format', "%T\n", 'GIF:'.$path]);
                $inspect->mustRun();
                $this->assertSame("12\n24", trim($inspect->getOutput()));
            } finally {
                unlink($path);
            }
        } finally {
            unlink($input);
        }
    }

    public function test_svg_is_optimized_without_changing_content(): void
    {
        $source = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><!-- removable annotation '.str_repeat('a', 100).'--><rect width="100" height="100" fill="red"/></svg>';
        $response = $this->postJson(route('images.store', 'compress-images'), [
            'image' => UploadedFile::fake()->createWithContent('logo.svg', $source),
            'quality' => 80,
        ]);

        $response->assertOk()->assertDownload('logo.svg');
        $path = $response->baseResponse->getFile()->getPathname();

        try {
            $content = file_get_contents($path);
            $this->assertLessThan(strlen($source), strlen($content));
            $this->assertStringContainsString('fill="red"', $content);
            $this->assertStringNotContainsString('removable annotation', $content);
        } finally {
            unlink($path);
        }
    }

    public function test_wrong_file_types_are_rejected(): void
    {
        $this->postJson(route('images.store', 'png-to-webp'), [
            'image' => UploadedFile::fake()->createWithContent('image.png', $this->imageContent('jpeg')),
            'quality' => 80,
        ])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->postJson(route('images.store', 'compress-images'), [
            'image' => UploadedFile::fake()->createWithContent('image.png', 'not an image'),
            'quality' => 80,
        ])->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    private function imageContent(string $format): string
    {
        $image = imagecreatetruecolor(320, 200);
        imagefilledrectangle($image, 0, 0, 319, 199, imagecolorallocate($image, 30, 100, 160));
        imagefilledellipse($image, 160, 100, 200, 140, imagecolorallocate($image, 170, 80, 50));

        ob_start();
        if ($format === 'jpeg') {
            imagejpeg($image, null, 100);
        } else {
            imagepng($image, null, 0);
        }

        return ob_get_clean();
    }
}
