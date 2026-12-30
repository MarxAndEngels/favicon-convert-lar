<?php

namespace App\Console\Commands;

use App\Services\GiteaLocalIndex;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('gitea:export {path? : Path to the exported JSON file}')]
#[Description('Export the local domain index without credentials or repository contents')]
class ExportGiteaIndex extends Command
{
    public function handle(GiteaLocalIndex $localIndex): int
    {
        if (! app()->isLocal()) {
            $this->error('Экспорт доступен только на локальном компьютере.');

            return self::FAILURE;
        }

        $snapshot = $localIndex->read((string) config('services.gitea.token'));
        if ($snapshot === null) {
            $this->error('Сначала откройте локальный поиск и дождитесь заполнения базы.');

            return self::FAILURE;
        }

        $repositories = [];
        foreach ($snapshot['repositories'] as $repository) {
            if ($repository['domains'] !== []) {
                $repositories[] = [
                    'name' => $repository['name'],
                    'version' => $repository['version'],
                    'domains' => $repository['domains'],
                ];
            }
        }

        $path = $this->argument('path') ?? storage_path('app/private/gitea-domains.json');
        $data = json_encode([
            'updated_at' => $snapshot['updated_at'],
            'repositories' => $repositories,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $data, LOCK_EX) === false) {
            $this->error('Не удалось записать файл.');

            return self::FAILURE;
        }
        chmod($path, 0600);
        $this->info('Файл создан: '.$path);

        return self::SUCCESS;
    }
}
