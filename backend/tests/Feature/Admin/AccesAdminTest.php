<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Vérifie la protection par rôle sur des routes factices (les vraies routes admin
 * arrivent aux sous-étapes suivantes ; elles utiliseront les mêmes middlewares).
 */
class AccesAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::prefix('api/v1/_test')->group(function () {
            Route::get('/admin', fn () => response()->json(['ok' => true]))->middleware(['auth:sanctum', 'role:ADMIN|SUPER_ADMIN']);
            Route::get('/super', fn () => response()->json(['ok' => true]))->middleware(['auth:sanctum', 'role:SUPER_ADMIN']);
        });
    }

    public function test_anonyme_refuse_401(): void
    {
        $this->getJson('/api/v1/_test/admin')->assertStatus(401)->assertJsonPath('success', false);
        $this->getJson('/api/v1/_test/super')->assertStatus(401);
    }

    public function test_client_refuse_403_partout(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/_test/admin')->assertStatus(403)->assertJsonPath('success', false);
        $this->getJson('/api/v1/_test/super')->assertStatus(403);
    }

    public function test_admin_accede_a_admin_mais_pas_au_super_admin(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/_test/admin')->assertOk();
        $this->getJson('/api/v1/_test/super')->assertStatus(403);
    }

    public function test_super_admin_accede_a_tout(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $this->getJson('/api/v1/_test/admin')->assertOk();
        $this->getJson('/api/v1/_test/super')->assertOk();
    }
}
