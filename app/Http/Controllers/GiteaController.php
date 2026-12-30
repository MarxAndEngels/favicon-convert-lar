<?php

namespace App\Http\Controllers;

use App\Services\GiteaLocalIndex;
use App\Services\GiteaRepositoryScanner;
use App\Services\GiteaSecretIndex;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use RuntimeException;

class GiteaController extends Controller
{
    private const CACHE_TTL = 900;

    private const SNAPSHOT_TTL = 86400;

    private const MARKERS = ['nuxt-2', 'nuxt2', 'nuxt-3', 'nuxt3', 'nuxt-4', 'nuxt4'];

    private const EXCLUDED_REPOSITORIES = ['it/paritet-template-nuxt4'];

    public function show(): View
    {

        return view('gitea', ['tool' => 'gitea']);
    }

    public function index(GiteaLocalIndex $localIndex, GiteaSecretIndex $secretIndex): JsonResponse
    {
        if ($secretIndex->enabled()) {
            try {
                $snapshot = $secretIndex->read();

                return $this->indexResponse($snapshot['repositories'], true, $snapshot['updated_at'], 'secret_file');
            } catch (RuntimeException $exception) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }
        }

        $token = (string) config('services.gitea.token');
        if (! preg_match('/^[\x21-\x7e]{1,512}$/D', $token)) {
            return response()->json(['message' => 'Укажите GITEA_TOKEN в файле .env проекта.'], 422);
        }

        $saved = $localIndex->read($token);
        if ($saved !== null && Carbon::parse($saved['updated_at'])->greaterThan(now()->subSeconds(self::CACHE_TTL))) {
            return $this->indexResponse($saved['repositories'], true, $saved['updated_at']);
        }

        $snapshotKey = $this->cacheKey($token, 'index:snapshot');
        $repositories = $this->cachedIndex($token);
        if ($repositories !== null) {
            Cache::put($snapshotKey, $repositories, self::SNAPSHOT_TTL);
            $saved = $localIndex->store($token, $repositories);
            if ($saved !== null) {
                return $this->indexResponse($saved['repositories'], true, $saved['updated_at']);
            }

            return $this->indexResponse($repositories, true);
        }

        if ($saved !== null) {
            return $this->indexResponse($saved['repositories'], false, $saved['updated_at']);
        }

        return $this->indexResponse(Cache::get($snapshotKey, []), false);
    }

    private function indexResponse(array $repositories, bool $fresh, ?string $updatedAt = null, ?string $source = null): JsonResponse
    {
        return response()->json([
            'repositories' => $this->searchableRepositories($repositories),
            'fresh' => $fresh,
            'source' => $source ?? ($updatedAt !== null ? 'local_database' : 'cache'),
            'updated_at' => $updatedAt,
        ])->header('Cache-Control', 'no-store');
    }

    public function repositories(Request $request, GiteaRepositoryScanner $scanner): JsonResponse
    {
        $data = $request->validate([
            'page' => ['required', 'integer', 'min:1'],
            'version' => ['sometimes', 'integer', 'in:2,3,4'],
            'marker' => ['sometimes', 'string', 'in:'.implode(',', self::MARKERS)],
            'refresh' => ['sometimes', 'boolean'],
        ]);

        $version = (int) ($data['version'] ?? 3);
        $marker = $data['marker'] ?? ($version === 2 ? 'nuxt-2' : 'nuxt'.$version);

        return $this->scan($this->pageKey($marker, (int) $data['page']), $request->boolean('refresh'), fn (string $token) => $scanner->repositories($token, (int) $data['page'], $marker));
    }

    public function inspect(Request $request, GiteaRepositoryScanner $scanner): JsonResponse
    {
        $data = $request->validate([
            'repository' => ['required', 'string', 'max:255', 'regex:~^[a-zA-Z0-9_][\w.-]*/[\w.-]*nuxt-?[234](?!\d)[\w.-]*$~iD'],
            'refresh' => ['sometimes', 'boolean'],
        ]);

        return $this->scan($this->repositoryKey($data['repository']), $request->boolean('refresh'), fn (string $token) => $scanner->inspect($token, $data['repository']));
    }

    private function scan(string $key, bool $refresh, callable $operation): JsonResponse
    {
        $token = (string) config('services.gitea.token');
        if (! preg_match('/^[\x21-\x7e]{1,512}$/D', $token)) {
            return response()->json(['message' => 'Укажите GITEA_TOKEN в файле .env проекта.'], 422);
        }

        $cacheKey = $this->cacheKey($token, $key);

        try {
            if ($refresh) {
                $data = $operation($token);
                Cache::put($cacheKey, $data, self::CACHE_TTL);
            } else {
                $data = Cache::remember($cacheKey, self::CACHE_TTL, fn () => $operation($token));
            }

            if (isset($data['repositories'])) {
                $data['repositories'] = $this->searchableRepositories($data['repositories']);
            }

            return response()->json($data)->header('Cache-Control', 'no-store');
        } catch (ConnectionException $exception) {
            preg_match('/cURL error (\d+)/i', $exception->getMessage(), $matches);
            $code = (int) ($matches[1] ?? 0);
            $message = match ($code) {
                6 => 'Не удалось разрешить адрес сервера Gitea (DNS).',
                7 => 'Не удалось установить сетевое соединение с Gitea.',
                28 => 'Сервер Gitea не ответил за отведённое время.',
                35, 60 => 'Не удалось установить защищённое HTTPS-соединение с Gitea.',
                default => 'Не удалось подключиться к Gitea.',
            };

            return response()->json(['message' => $message, 'connection_error_code' => $code], 502);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 502);
        }
    }

    /** @return array|null Complete repository data, or null if any page or file is stale. */
    private function cachedIndex(string $token): ?array
    {
        $repositories = [];
        foreach (self::MARKERS as $marker) {
            $page = 1;
            while ($page !== null) {
                $cached = Cache::get($this->cacheKey($token, $this->pageKey($marker, $page)));
                if ($cached === null) {
                    return null;
                }
                foreach ($this->searchableRepositories($cached['repositories']) as $repository) {
                    $repositories[$repository['name']] = $repository;
                }
                $page = $cached['next'];
            }
        }

        foreach ($repositories as $name => $repository) {
            $cached = Cache::get($this->cacheKey($token, $this->repositoryKey($name)));
            if ($cached === null) {
                return null;
            }
            $repositories[$name] = array_merge($repository, $cached);
        }

        return array_values($repositories);
    }

    private function searchableRepositories(array $repositories): array
    {
        return array_values(array_filter($repositories, fn (array $repository) => ! in_array(strtolower($repository['name']), self::EXCLUDED_REPOSITORIES, true)));
    }

    private function pageKey(string $marker, int $page): string
    {
        return 'marker:'.$marker.':page:'.$page;
    }

    private function repositoryKey(string $repository): string
    {
        $cacheVersion = preg_match('~nuxt-?4(?!\d)~i', $repository) ? 'v2' : 'v3';

        return 'repository:'.$cacheVersion.':'.$repository;
    }

    private function cacheKey(string $token, string $key): string
    {
        return 'gitea:'.hash('sha256', $token).':'.$key;
    }
}
