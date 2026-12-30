<?php

namespace Tests\Feature;

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GiteaAccessTest extends TestCase
{
    private const PASSWORD = 'test-password-for-gitea';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'cache.limiter' => 'array', 'session.driver' => 'array']);
        $this->app->instance(RateLimiter::class, new RateLimiter(Cache::store('array')));
    }

    public function test_unconfigured_gitea_is_unavailable(): void
    {
        config(['services.gitea.token' => null, 'services.gitea.access_password' => null]);

        $this->get('/gitea')->assertNotFound();
        $this->get('/gitea/login')->assertNotFound();
        $this->postJson('/gitea/index')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('Домены Gitea');
    }

    public function test_public_requests_cannot_read_private_repository_data(): void
    {
        $this->configureGitea();
        Http::preventStrayRequests();

        $this->get('/gitea')->assertRedirect(route('gitea.login'));
        $this->get('/gitea/login')->assertOk()->assertSee('Пароль доступа');
        $this->postJson('/gitea/index')->assertUnauthorized();
        $this->postJson('/gitea/repositories', ['page' => 1])->assertUnauthorized();
        $this->postJson('/gitea/inspect', ['repository' => 'it/example-nuxt3'])->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_correct_password_unlocks_gitea_and_logout_locks_it_again(): void
    {
        $this->configureGitea();
        Http::preventStrayRequests();
        Http::fake([
            'https://git.ri-advance.ru/api/v1/repos/search*' => Http::response(['data' => [
                ['name' => 'example-nuxt3', 'full_name' => 'it/example-nuxt3'],
            ]]),
            'https://git.ri-advance.ru/api/v1/repos/it/example-nuxt3/contents/app/variables.ts' => Http::response([
                'encoding' => 'base64', 'content' => base64_encode("const site = { domain: 'example.ru' }"),
            ]),
        ]);

        $this->post('/gitea/login', ['password' => 'incorrect'])->assertSessionHasErrors('password');
        $this->postJson('/gitea/index')->assertUnauthorized();
        $this->post('/gitea/login', ['password' => self::PASSWORD])->assertRedirect(route('gitea.show'));
        $this->get('/gitea')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson('/gitea/index')->assertOk();
        $this->postJson('/gitea/repositories', ['page' => 1])->assertOk()->assertJsonPath('repositories.0.name', 'it/example-nuxt3');
        $this->postJson('/gitea/inspect', ['repository' => 'it/example-nuxt3'])->assertOk()->assertJsonPath('domains.0', 'example.ru');
        $this->post('/gitea/logout')->assertRedirect(route('gitea.login'));
        $this->postJson('/gitea/index')->assertUnauthorized();
    }

    public function test_changing_the_password_invalidates_existing_access(): void
    {
        $this->configureGitea();
        $this->post('/gitea/login', ['password' => self::PASSWORD])->assertRedirect(route('gitea.show'));
        config(['services.gitea.access_password' => 'another-test-password']);

        $this->postJson('/gitea/index')->assertUnauthorized();
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        $this->configureGitea();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.25']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/gitea/login', ['password' => 'incorrect'])->assertRedirect()->assertSessionHasErrors('password');
        }

        $this->post('/gitea/login', ['password' => self::PASSWORD])->assertTooManyRequests();
    }

    private function configureGitea(): void
    {
        config(['services.gitea.enabled' => true, 'services.gitea.token' => 'test-token', 'services.gitea.access_password' => self::PASSWORD]);
    }
}
