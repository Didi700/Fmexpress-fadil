<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeederEtCommandeTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_ne_cree_rien_hors_local(): void
    {
        foreach (['production', 'staging', 'testing'] as $env) {
            $this->app->detectEnvironment(fn () => $env);
            $this->app->make(DatabaseSeeder::class)->run();
        }

        $this->assertSame(0, User::count());
    }

    public function test_seeder_en_local_cree_des_comptes_au_mot_de_passe_valide(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->app->make(DatabaseSeeder::class)->run();

        $this->assertSame(1, User::where('role', 'SUPER_ADMIN')->count());
        $this->assertTrue(Hash::check('password123', User::where('role', 'ADMIN')->first()->password));
        $this->postJson('/api/v1/auth/login', ['email' => 'marie@fmexpress.test', 'password' => 'password123'])->assertOk();
    }

    public function test_admin_create_cree_un_super_admin(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Prénom', 'Awa')
            ->expectsQuestion('Nom', 'Dossou')
            ->expectsQuestion('Adresse e-mail', 'Awa@Fmexpress.test')
            ->expectsChoice('Rôle', 'SUPER_ADMIN', ['ADMIN', 'SUPER_ADMIN'])
            ->expectsQuestion('Mot de passe (8 caractères minimum)', 'unmotdepasse1')
            ->expectsQuestion('Confirmez le mot de passe', 'unmotdepasse1')
            ->assertSuccessful();

        $user = User::firstWhere('email', 'awa@fmexpress.test');
        $this->assertSame('SUPER_ADMIN', $user->role);
        $this->assertTrue(Hash::check('unmotdepasse1', $user->password));
        $this->assertNotSame('unmotdepasse1', $user->password);
    }

    public function test_admin_create_refuse_mot_de_passe_court_ou_different(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Prénom', 'A')->expectsQuestion('Nom', 'B')->expectsQuestion('Adresse e-mail', 'a@b.fr')
            ->expectsChoice('Rôle', 'ADMIN', ['ADMIN', 'SUPER_ADMIN'])
            ->expectsQuestion('Mot de passe (8 caractères minimum)', 'court')
            ->expectsQuestion('Confirmez le mot de passe', 'autre')
            ->expectsOutputToContain('au moins 8 caractères')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_admin_create_refuse_un_email_pris_ou_reserve(): void
    {
        User::factory()->create(['email' => 'pris@b.fr']);
        User::factory()->admin()->create(['email' => 'supprime@b.fr'])->delete();

        foreach (['pris@b.fr' => 'déjà utilisée', 'supprime@b.fr' => 'reste réservé'] as $email => $message) {
            $this->artisan('admin:create')
                ->expectsQuestion('Prénom', 'A')->expectsQuestion('Nom', 'B')->expectsQuestion('Adresse e-mail', $email)
                ->expectsChoice('Rôle', 'ADMIN', ['ADMIN', 'SUPER_ADMIN'])
                ->expectsQuestion('Mot de passe (8 caractères minimum)', 'unmotdepasse1')
                ->expectsQuestion('Confirmez le mot de passe', 'unmotdepasse1')
                ->expectsOutputToContain($message)
                ->assertFailed();
        }
    }

    public function test_admin_create_refuse_le_mode_non_interactif(): void
    {
        $this->artisan('admin:create', ['--no-interaction' => true])->assertFailed();

        $this->assertSame(0, User::count());
    }
}
