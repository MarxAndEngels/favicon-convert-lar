<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProcessImageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'image' => ['required', 'file', 'max:15360'],
            'quality' => ['required', 'integer', 'min:20', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'image.required' => 'Загрузите изображение.',
            'image.max' => 'Максимальный размер файла — 15 МБ.',
            'quality.min' => 'Качество должно быть от 20 до 100%.',
            'quality.max' => 'Качество должно быть от 20 до 100%.',
        ];
    }
}
