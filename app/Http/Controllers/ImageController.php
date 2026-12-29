<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProcessImageRequest;
use App\Services\ImageProcessor;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImageController extends Controller
{
    private const TOOLS = [
        'png-to-webp' => [
            'title' => 'PNG в WebP',
            'description' => 'Преобразуйте PNG в современный формат WebP с сохранением прозрачности и исходных пропорций.',
            'source' => 'PNG',
            'target' => 'WEBP',
            'accept' => '.png,image/png',
            'button' => 'Конвертировать в WebP',
        ],
        'jpg-to-webp' => [
            'title' => 'JPG в WebP',
            'description' => 'Преобразуйте фотографии JPEG в компактные WebP без изменения их размеров.',
            'source' => 'JPG / JPEG',
            'target' => 'WEBP',
            'accept' => '.jpg,.jpeg,image/jpeg',
            'button' => 'Конвертировать в WebP',
        ],
        'compress-images' => [
            'title' => 'Сжатие изображений',
            'description' => 'Уменьшайте размер изображений, сохраняйте исходный формат и выбирайте подходящее качество.',
            'source' => 'Изображения',
            'target' => 'ИСТОЧНИК',
            'accept' => '.jpg,.jpeg,.png,.webp,.gif,.avif,.heic,.heif,.tif,.tiff,.bmp,.ico,.svg,image/*',
            'button' => 'Сжать изображения',
        ],
    ];

    public function show(string $tool): View
    {
        return view('images', ['tool' => $tool, 'settings' => self::TOOLS[$tool]]);
    }

    public function store(ProcessImageRequest $request, string $tool, ImageProcessor $processor): BinaryFileResponse
    {
        $result = $processor->process($request->file('image'), $tool, (int) $request->validated('quality'));

        return response()->download($result['path'], $result['name'], [
            'Content-Type' => $result['mime'],
            'X-Output-Extension' => $result['extension'],
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
