<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateFaviconRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $domain = $this->input('domain');

        if (! is_string($domain)) {
            return;
        }

        $domain = trim($domain);

        if ($domain !== '' && ! preg_match('~^https?://~i', $domain)) {
            $domain = 'https://'.$domain;
        }

        $this->merge(['domain' => $domain]);
    }

    public function rules(): array
    {
        return [
            'logo' => ['required', 'file', 'max:2048'],
            'domain' => ['required', 'string', 'url:http,https', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'logo.required' => 'Загрузите файл SVG.',
            'logo.max' => 'Максимальный размер SVG — 2 МБ.',
            'domain.required' => 'Укажите домен сайта.',
            'domain.url' => 'Введите корректный домен или HTTP(S)-адрес.',
        ];
    }
}
