<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

class GiteaSecretIndex
{
    public function enabled(): bool
    {
        return ! app()->isLocal() && (bool) config('services.gitea.enabled') && (bool) config('services.gitea.public_index');
    }

    public function available(): bool
    {
        return $this->enabled() && is_readable((string) config('services.gitea.index_file'));
    }

    /** @return array{repositories: array, updated_at: string} */
    public function read(): array
    {
        $path = (string) config('services.gitea.index_file');
        if (! $this->available()) {
            throw new RuntimeException('Сохранённый список доменов недоступен.');
        }

        try {
            $contents = file_get_contents($path);
            $data = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data) || ! is_string($data['updated_at'] ?? null) || ! is_array($data['repositories'] ?? null)) {
                throw new RuntimeException('Invalid domain index.');
            }
            $updatedAt = Carbon::parse($data['updated_at'])->toIso8601String();
            $repositories = [];
            foreach ($data['repositories'] as $entry) {
                $repository = $this->repository($entry);
                $repositories[$repository['name']] = $repository;
            }

            return ['repositories' => array_values($repositories), 'updated_at' => $updatedAt];
        } catch (Throwable) {
            throw new RuntimeException('Файл со списком доменов имеет неверный формат.');
        }
    }

    private function repository(array $entry): array
    {
        $name = $entry['name'] ?? '';
        $version = $entry['version'] ?? 0;
        $domains = $entry['domains'] ?? null;
        if (! is_string($name) || ! in_array($version, [2, 3, 4], true) || ! is_array($domains)
            || ! preg_match('~^[a-zA-Z0-9_][\w.-]*/[\w.-]*nuxt-?'.$version.'(?!\d)[\w.-]*$~iD', $name)) {
            throw new RuntimeException('Invalid repository.');
        }

        $labels = [];
        foreach ($domains as $domain) {
            if (! is_string($domain) || ! str_contains($domain, '.') || ! filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                throw new RuntimeException('Invalid domain.');
            }
            $domain = strtolower($domain);
            $label = idn_to_utf8($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            $labels[$domain] = $label !== false ? $label : $domain;
        }

        return [
            'name' => $name,
            'url' => GiteaRepositoryScanner::URL.'/'.$name,
            'version' => $version,
            'domains' => array_keys($labels),
            'domain_labels' => $labels,
            'status' => $labels ? 'Найдено' : 'Домены не найдены',
        ];
    }
}
