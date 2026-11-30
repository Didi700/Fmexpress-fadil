<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** L'app mobile lit Retry-After pour afficher un compte à rebours sur les réponses 429. */
class RetryAfterTest extends TestCase
{
    use RefreshDatabase;

    private function verifier429(\Illuminate\Testing\TestResponse $r): void
    {
        $r->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null)
            ->assertHeader('Retry-After');

        $attente = $r->headers->get('Retry-After');
        $this->assertMatchesRegularExpression('/^\d+$/', (string) $attente, 'Retry-After doit être un nombre de secondes.');
        $this->assertGreaterThanOrEqual(1, (int) $attente);
        $this->assertLessThanOrEqual(60, (int) $attente);
    }

    public function test_429_du_suivi_public_contient_retry_after(): void
    {
        foreach (range(1, 20) as $i) {
            $this->getJson('/api/v1/suivi/FM2026119999')->assertStatus(404);
        }

        $this->verifier429($this->getJson('/api/v1/suivi/FM2026119999'));
    }

    public function test_429_de_l_inscription_contient_retry_after(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/auth/register', [])->assertStatus(422);
        }

        $this->verifier429($this->postJson('/api/v1/auth/register', []));
    }

    public function test_429_de_connexion_contient_toujours_retry_after(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'x'])->assertStatus(401);
        }

        $this->verifier429($this->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'x']));
    }
}
