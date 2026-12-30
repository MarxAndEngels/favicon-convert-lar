<?php

namespace Tests\Feature;

use App\Services\GiteaLocalIndex;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GiteaLocalIndexTest extends TestCase
{
    private const TOKEN = 'test-local-gitea-token';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'cache.limiter' => 'array',
            'services.gitea.enabled' => true,
            'services.gitea.token' => self::TOKEN,
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');
        $this->app->instance('env', 'local');
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        Http::preventStrayRequests();
    }

    public function test_local_index_remains_searchable_after_the_cache_expires(): void
    {
        $repository = [
            'name' => 'it/example-nuxt3',
            'url' => 'https://git.ri-advance.ru/it/example-nuxt3',
            'version' => 3,
            'domains' => ['example.ru'],
            'domain_labels' => ['example.ru' => 'example.ru'],
            'status' => 'Найдено',
        ];
        app(GiteaLocalIndex::class)->store(self::TOKEN, [$repository]);
        Cache::store('array')->flush();
        $this->withSession(['_token' => 'local-test-csrf-token']);
        $this->withHeader('X-CSRF-TOKEN', 'local-test-csrf-token');

        $this->postJson('/gitea/index')->assertOk()
            ->assertJsonPath('source', 'local_database')
            ->assertJsonPath('fresh', true)
            ->assertJsonPath('repositories.0.domains.0', 'example.ru');

        $this->travel(16)->minutes();

        $this->postJson('/gitea/index')->assertOk()
            ->assertJsonPath('source', 'local_database')
            ->assertJsonPath('fresh', false)
            ->assertJsonPath('repositories.0.domains.0', 'example.ru');

        Http::assertNothingSent();
    }

    public function test_stored_data_is_scoped_to_the_local_environment_and_token(): void
    {
        $index = app(GiteaLocalIndex::class);
        $index->store(self::TOKEN, [['name' => 'it/example-nuxt3', 'domains' => ['example.ru']]]);

        $this->assertNotNull($index->read(self::TOKEN));
        $this->assertNull($index->read('a-different-token'));
        $this->app->instance('env', 'production');
        $this->assertNull($index->read(self::TOKEN));
        $this->assertNull($index->store(self::TOKEN, []));
    }
}
