<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class FaviconGeneratorTest extends TestCase
{
    #[DataProvider('logoDimensions')]
    public function test_it_generates_complete_centered_favicon_archive(int $width, int $height): void
    {
        $svg = "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $width $height\"><rect width=\"$width\" height=\"$height\" fill=\"#c24d42\"/></svg>";

        $response = $this->postJson(route('favicon.store'), [
            'logo' => UploadedFile::fake()->createWithContent('logo.svg', $svg),
            'domain' => 'example.com',
        ]);

        $response->assertOk()->assertDownload('favicons.zip');
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));

        try {
            $sizes = [
                'apple-touch-icon-120x120-precomposed.png' => [120, 120],
                'apple-touch-icon-120x120.png' => [120, 120],
                'apple-touch-icon-512x512.png' => [512, 512],
                'apple-touch-icon.png' => [180, 180],
                'google-touch-icon.png' => [512, 512],
                'maskable_icon_192.png' => [192, 192],
                'maskable_icon_512.png' => [512, 512],
                'preview.png' => [1200, 630],
            ];

            $this->assertSame(12, $zip->numFiles);

            foreach ($sizes as $name => $dimensions) {
                $image = imagecreatefromstring($zip->getFromName($name));
                $this->assertSame($dimensions, [imagesx($image), imagesy($image)], $name);
            }

            $icon = imagecreatefromstring($zip->getFromName('google-touch-icon.png'));
            $this->assertSame(0xC24D42, imagecolorat($icon, 256, 256) & 0xFFFFFF);

            if ($width > $height) {
                $this->assertSame(127, (imagecolorat($icon, 256, 0) >> 24) & 127);
                $this->assertSame(0xC24D42, imagecolorat($icon, 0, 256) & 0xFFFFFF);
            } elseif ($height > $width) {
                $this->assertSame(127, (imagecolorat($icon, 0, 256) >> 24) & 127);
                $this->assertSame(0xC24D42, imagecolorat($icon, 256, 0) & 0xFFFFFF);
            } else {
                $this->assertSame(0xC24D42, imagecolorat($icon, 0, 0) & 0xFFFFFF);
            }

            $preview = imagecreatefromstring($zip->getFromName('preview.png'));
            $this->assertSame(0xFFFFFF, imagecolorat($preview, 0, 0) & 0xFFFFFF);
            $this->assertSame(0xC24D42, imagecolorat($preview, 600, 315) & 0xFFFFFF);
            $this->assertSame(0xFFFFFF, imagecolorat($preview, 600, 100) & 0xFFFFFF);

            $maskable = imagecreatefromstring($zip->getFromName('maskable_icon_512.png'));
            $this->assertSame(0xFFFFFF, imagecolorat($maskable, 0, 0) & 0xFFFFFF);
            $this->assertSame(0xC24D42, imagecolorat($maskable, 256, 256) & 0xFFFFFF);

            $manifest = json_decode($zip->getFromName('manifest.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('example.com', $manifest['name']);
            $this->assertSame('https://example.com', $manifest['start_url']);
            $this->assertSame('maskable', $manifest['icons'][1]['purpose']);

            $this->assertStringContainsString('prefers-color-scheme:dark', $zip->getFromName('favicon.svg'));
            $this->assertStringContainsString('xMidYMid meet', $zip->getFromName('favicon.svg'));
            $this->assertStringContainsString('#000', $zip->getFromName('mask-icon.svg'));
            $this->assertSame([0, 1, 2], array_values(unpack('v3', substr($zip->getFromName('favicon.ico'), 0, 6))));
        } finally {
            $zip->close();
            unlink($path);
        }
    }

    public static function logoDimensions(): array
    {
        return [
            'wide' => [300, 100],
            'square' => [100, 100],
            'tall' => [100, 300],
        ];
    }

    #[DataProvider('previewLogoColors')]
    public function test_preview_background_is_chosen_from_visible_logo_colors(string $color, string $theme, int $background): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 160"><rect x="30" y="40" width="240" height="80" fill="'.$color.'"/></svg>';

        $response = $this->postJson(route('favicon.store'), [
            'logo' => UploadedFile::fake()->createWithContent('logo.svg', $svg),
            'domain' => 'example.com',
        ]);

        $response->assertOk()->assertHeader('X-Preview-Theme', $theme);
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));

        try {
            $preview = imagecreatefromstring($zip->getFromName('preview.png'));
            $this->assertSame([1200, 630], [imagesx($preview), imagesy($preview)]);
            $this->assertSame($background, imagecolorat($preview, 0, 0) & 0xFFFFFF);
            $this->assertSame($background, imagecolorat($preview, 1199, 629) & 0xFFFFFF);
            $this->assertSame(hexdec(ltrim($color, '#')), imagecolorat($preview, 600, 315) & 0xFFFFFF);
        } finally {
            $zip->close();
            unlink($path);
        }
    }

    public static function previewLogoColors(): array
    {
        return [
            'white logo' => ['#ffffff', 'dark', 0x161824],
            'light logo' => ['#f9edab', 'dark', 0x161824],
            'black logo' => ['#171717', 'light', 0xFFFFFF],
            'colored logo' => ['#c24d42', 'light', 0xFFFFFF],
        ];
    }

    public function test_it_rejects_unsafe_svg_and_invalid_domain(): void
    {
        $this->postJson(route('favicon.store'), [
            'logo' => UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><script>alert(1)</script></svg>'),
            'domain' => 'example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors('logo');

        $this->postJson(route('favicon.store'), [
            'logo' => UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><image href="https://example.com/test.png"/></svg>'),
            'domain' => 'example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors('logo');

        $this->postJson(route('favicon.store'), [
            'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"/>'),
            'domain' => 'invalid address',
        ])->assertUnprocessable()->assertJsonValidationErrors('domain');
    }
}
