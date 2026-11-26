<?php

namespace Tests\Feature;

use App\Models\Envoi;
use App\Models\User;
use App\Services\EnvoiService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class NumeroSuiviTest extends TestCase
{
    use RefreshDatabase;

    private function prefixe(): string
    {
        return 'FM'.date('Y').date('m');
    }

    private function donnees(): array
    {
        return [
            'expediteur_ville' => 'Paris', 'expediteur_adresse' => '1 rue X', 'expediteur_code_postal' => '75001',
            'destinataire_nom' => 'Koffi Mensah', 'destinataire_telephone' => '+22997000000',
            'destinataire_adresse' => 'Haie Vive', 'destinataire_ville' => 'Cotonou',
            'mode_livraison' => 'EXPRESS',
            'articles' => [['categorie' => 'DOCUMENT', 'quantite' => 1, 'poids' => 1]],
        ];
    }

    public function test_premier_numero_du_mois(): void
    {
        $numero = Envoi::generateNumeroSuivi();

        $this->assertSame($this->prefixe().'0001', $numero);
        $this->assertSame(12, strlen($numero));
        $this->assertMatchesRegularExpression('/^FM\d{10}$/', $numero);
    }

    public function test_incremente_a_partir_du_dernier(): void
    {
        Envoi::factory()->create(['numero_suivi' => $this->prefixe().'0007']);

        $this->assertSame($this->prefixe().'0008', Envoi::generateNumeroSuivi());
    }

    public function test_un_ancien_mois_ne_compte_pas(): void
    {
        Envoi::factory()->create(['numero_suivi' => 'FM2020010500']);

        $this->assertSame($this->prefixe().'0001', Envoi::generateNumeroSuivi());
    }

    public function test_limite_de_9999_envois_par_mois(): void
    {
        Envoi::factory()->create(['numero_suivi' => $this->prefixe().'9999']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('9999');

        Envoi::generateNumeroSuivi();
    }

    public function test_la_base_refuse_un_numero_en_double(): void
    {
        Envoi::factory()->create(['numero_suivi' => 'FM2026110001']);

        $this->expectException(UniqueConstraintViolationException::class);

        Envoi::factory()->create(['numero_suivi' => 'FM2026110001']);
    }

    public function test_creation_rejouee_apres_un_conflit_d_unicite(): void
    {
        $echecs = 0;
        Envoi::creating(function () use (&$echecs) {
            if ($echecs < 1) {
                $echecs++;
                throw new UniqueConstraintViolationException('sqlite', 'insert', [], new \Exception('doublon'));
            }
        });

        $envoi = app(EnvoiService::class)->creer(User::factory()->create(), $this->donnees());

        $this->assertSame(1, $echecs);
        $this->assertSame(1, Envoi::count());
        $this->assertSame($this->prefixe().'0001', $envoi->numero_suivi);
        $this->assertCount(1, $envoi->lignes);
    }

    public function test_abandon_apres_3_conflits_et_rien_n_est_enregistre(): void
    {
        $tentatives = 0;
        Envoi::creating(function () use (&$tentatives) {
            $tentatives++;
            throw new UniqueConstraintViolationException('sqlite', 'insert', [], new \Exception('doublon'));
        });

        try {
            app(EnvoiService::class)->creer(User::factory()->create(), $this->donnees());
            $this->fail('Une exception était attendue.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(3, $tentatives);
            $this->assertSame(0, Envoi::count());
        }
    }

    public function test_creations_successives_donnent_des_numeros_distincts_et_croissants(): void
    {
        $user = User::factory()->create();
        $service = app(EnvoiService::class);

        $numeros = collect(range(1, 5))->map(fn () => $service->creer($user, $this->donnees())->numero_suivi);

        $this->assertSame($numeros->sort()->values()->all(), $numeros->all());
        $this->assertCount(5, $numeros->unique());
        $this->assertSame($this->prefixe().'0005', $numeros->last());
    }
}
