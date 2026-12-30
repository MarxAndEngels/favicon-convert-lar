<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GiteaPublicIndexTest extends TestCase
{
    public function test_public_index_exposes_only_the_exported_catalog(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'gitea-index-');
        file_put_contents($file, json_encode([
            'updated_at' => '2026-01-01T10:00:00+00:00',
            'repositories' => [
                ['name' => 'it/example-nuxt3', 'version' => 3, 'domains' => ['xn--e1afmkfd.xn--p1ai']],
                ['name' => 'it/paritet-template-nuxt4', 'version' => 4, 'domains' => ['example.test']],
            ],
        ]));
        config([
            'services.gitea.enabled' => true,
            'services.gitea.public_index' => true,
            'services.gitea.index_file' => $file,
            'services.gitea.token' => 'private-test-token',
            'services.gitea.access_password' => 'private-test-password',
        ]);
        Http::preventStrayRequests();

        try {
            $this->get('/')->assertOk()->assertSee('Домены Gitea');
            $this->get('/gitea')->assertOk()->assertDontSee('Выйти');
            $this->get('/gitea/login')->assertRedirect(route('gitea.show'));
            $this->postJson('/gitea/index')->assertOk()
                ->assertJsonPath('source', 'secret_file')
                ->assertJsonPath('fresh', true)
                ->assertJsonCount(1, 'repositories')
                ->assertJsonPath('repositories.0.name', 'it/example-nuxt3')
                ->assertJsonFragment(['xn--e1afmkfd.xn--p1ai' => 'пример.рф'])
                ->assertDontSee('private-test-token');
            $this->postJson('/gitea/repositories', ['page' => 1])->assertNotFound();
            $this->postJson('/gitea/inspect', ['repository' => 'it/example-nuxt3'])->assertNotFound();
            config(['services.gitea.enabled' => false]);
            $this->get('/')->assertDontSee('Домены Gitea');
            $this->get('/gitea')->assertNotFound();
            $this->postJson('/gitea/index')->assertNotFound();
        } finally {
            unlink($file);
        }

        Http::assertNothingSent();
    }

    public function test_public_mode_without_uploaded_index_does_not_fall_back_to_private_gitea(): void
    {
        config([
            'services.gitea.enabled' => true,
            'services.gitea.public_index' => true,
            'services.gitea.index_file' => sys_get_temp_dir().'/gitea-missing-'.uniqid(),
            'services.gitea.token' => 'private-test-token',
            'services.gitea.access_password' => 'private-test-password',
        ]);
        Http::preventStrayRequests();
        $this->get('/gitea')->assertNotFound();
        $this->postJson('/gitea/index')->assertNotFound();
        $this->postJson('/gitea/repositories', ['page' => 1])->assertNotFound();
        Http::assertNothingSent();
    }
}
