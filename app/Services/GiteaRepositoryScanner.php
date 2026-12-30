<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GiteaRepositoryScanner
{
    public const URL = 'https://git.ri-advance.ru';

    private const VERSION_FILES = [
        2 => 'app/variables.js',
        3 => 'app/variables.ts',
        4 => 'app/_variables/config/clients',
    ];

    private const MANUAL_DOMAINS = [
        'it/ekbcars-sale-nuxt-2' => ['ekbcars-sale.ru'],
    ];

    private const PAGE_SIZE = 30;

    /** @return array{repositories: array, next: int|null} */
    public function repositories(string $token, int $page, string $marker): array
    {
        $version = (int) substr($marker, -1);
        $response = $this->client($token)->get('/repos/search', [
            'q' => $marker,
            'private' => 'true',
            'page' => $page,
            'limit' => self::PAGE_SIZE,
        ]);
        $this->checkResponse($response);
        $data = $response->json('data');
        if (! is_array($data)) {
            throw new RuntimeException('Gitea вернула неожиданный ответ.');
        }

        $repositories = [];
        foreach ($data as $repository) {
            $name = $repository['name'] ?? '';
            $fullName = $repository['full_name'] ?? '';
            if (! preg_match('~'.preg_quote($marker, '~').'(?!\d)~i', $name) || ! preg_match('~^[a-zA-Z0-9_][\w.-]*/[a-zA-Z0-9_][\w.-]*$~D', $fullName)) {
                continue;
            }
            $repositories[] = ['name' => $fullName, 'url' => self::URL.'/'.$fullName, 'version' => $version];
        }

        $hasNext = str_contains($response->header('Link') ?? '', 'rel="next"')
            || count($data) === self::PAGE_SIZE;

        return ['repositories' => $repositories, 'next' => $hasNext ? $page + 1 : null];
    }

    /** @return array{domains: list<string>, domain_labels?: array<string, string>, status: string} */
    public function inspect(string $token, string $repository): array
    {
        if (isset(self::MANUAL_DOMAINS[$repository])) {
            return $this->domainResult(self::MANUAL_DOMAINS[$repository]);
        }

        $name = explode('/', $repository, 2)[1];
        preg_match('~nuxt-?([234])(?!\d)~i', $name, $versionMatch);
        $version = (int) $versionMatch[1];
        $basePath = '/repos/'.$repository.'/contents/';
        $path = $basePath.self::VERSION_FILES[$version];
        $response = $this->client($token)->get($path);
        $missing = $response->status() === 404;
        $domains = [];
        if (! $missing) {
            $this->checkResponse($response);
            $domains = $version === 4
                ? $this->inspectClientFiles($token, $path, $response)
                : $this->extractDomains($this->decodeFile($response));
        }

        if ($version === 3 && $domains === []) {
            $path = $basePath.'app/config/clients';
            $directory = $this->client($token)->get($path);
            if ($directory->status() !== 404) {
                $this->checkResponse($directory);
                $domains = $this->inspectClientFiles($token, $path, $directory);
                $missing = false;
            }
        }

        if ($missing) {
            return ['domains' => [], 'status' => match ($version) {
                3 => 'Файл и каталог клиентов не найдены или нет доступа',
                4 => 'Каталог клиентов не найден или нет доступа',
                default => 'Файл не найден или нет доступа',
            }];
        }

        return $this->domainResult($domains);
    }

    /** @param list<string> $domains
     * @return array{domains: list<string>, domain_labels: array<string, string>, status: string}
     */
    private function domainResult(array $domains): array
    {
        $domainLabels = [];
        foreach ($domains as $domain) {
            $decoded = idn_to_utf8($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            $domainLabels[$domain] = $decoded !== false ? $decoded : $domain;
        }

        return ['domains' => $domains, 'domain_labels' => $domainLabels, 'status' => $domains ? 'Найдено' : 'Домены не найдены'];
    }

    /** @return list<string> */
    private function inspectClientFiles(string $token, string $path, Response $directory): array
    {
        $entries = $directory->json();
        if (! is_array($entries) || ! array_is_list($entries)) {
            throw new RuntimeException('Не удалось прочитать список файлов клиентов.');
        }

        $files = [];
        foreach ($entries as $entry) {
            $name = $entry['name'] ?? '';
            if (($entry['type'] ?? '') === 'file' && str_ends_with($name, '.ts')) {
                $files[] = $name;
            }
        }
        if ($files === []) {
            return [];
        }

        $responses = Http::pool(function (Pool $pool) use ($token, $path, $files): void {
            foreach ($files as $file) {
                $this->client($token, $pool->as($file))->get($path.'/'.rawurlencode($file));
            }
        }, concurrency: 4);

        $domains = [];
        foreach ($files as $file) {
            $response = $responses[$file] ?? null;
            if (! $response instanceof Response || $response->serverError()) {
                $response = $this->client($token)->get($path.'/'.rawurlencode($file));
            }
            $this->checkResponse($response);
            $domains = array_merge($domains, $this->extractDomains($this->decodeFile($response)));
        }

        return array_values(array_unique($domains));
    }

    private function decodeFile(Response $response): string
    {
        $content = $response->json('content');
        $source = is_string($content) ? base64_decode($content, true) : false;
        if ($source === false || $response->json('encoding') !== 'base64') {
            throw new RuntimeException('Не удалось прочитать содержимое файла.');
        }

        return $source;
    }

    /** @return list<string> */
    private function extractDomains(string $source): array
    {
        // Skip comments and unrelated string literals; capture literal values of domain properties.
        $pattern = <<<'REGEX'
~(?:/\*[\s\S]*?\*/|//[^\r\n]*)(*SKIP)(*F)|\b(?:domain)\b\s*[:=]\s*(['"`])([^'"`\r\n]+)\1|(['"])domain\3\s*:\s*(['"`])([^'"`\r\n]+)\4|(['"`])(?:\\.|(?!\6)[\s\S])*?\6(*SKIP)(*F)~i
REGEX;
        preg_match_all($pattern, $source, $matches, PREG_SET_ORDER);
        $domains = [];
        foreach ($matches as $match) {
            $value = trim($match[2] ?: $match[5]);
            $host = parse_url(str_contains($value, '://') ? $value : 'https://'.$value, PHP_URL_HOST);
            if (! is_string($host)) {
                continue;
            }
            $host = idn_to_ascii(rtrim($host, '.'), IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (is_string($host) && str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                $domains[] = $host;
            }
        }

        return array_values(array_unique($domains));
    }

    private function client(string $token, ?PendingRequest $request = null): PendingRequest
    {
        return ($request ?? Http::createPendingRequest())->baseUrl(self::URL.'/api/v1')
            ->acceptJson()
            ->withToken($token, 'token')
            ->withoutRedirecting()
            ->connectTimeout(10)
            ->timeout(25);
    }

    private function checkResponse(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        throw new RuntimeException(match ($response->status()) {
            401, 403 => 'Проверьте токен Gitea и права read:repository.',
            429 => 'Слишком много запросов к Gitea. Повторите попытку позже.',
            default => 'Не удалось получить данные Gitea (HTTP '.$response->status().').',
        });
    }
}
