<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Contrat API ⟷ types TypeScript partagés.
 *
 * Les exemples de réponses de `shared/contract/*.json` sont vérifiés de deux côtés :
 *  - ici : les CLÉS des vraies réponses de l'API doivent être exactement celles des exemples ;
 *  - côté mobile/web : `tsc` vérifie que ces exemples respectent les types de `shared/types`.
 * Toute dérive de l'API (champ ajouté, retiré, renommé) fait échouer ce test : il faut alors
 * mettre à jour les exemples ET les types, volontairement.
 */
class ContratApiTest extends TestCase
{
    use RefreshDatabase;

    /** Chemins (notation pointée) dont les CLÉS sont des données de configuration, pas une structure. */
    private const CARTES = ['data.categories', 'data.modes_livraison', 'data.statuts', 'data.statuts_paiement'];

    protected function dossier(): string
    {
        return base_path('../shared/contract');
    }

    private function appeler(string $methode, string $url, ?string $token = null, array $donnees = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($token ? ['Authorization' => 'Bearer '.$token] : [])->json($methode, $url, $donnees);
    }

    /** @return array<string, TestResponse> nom du fichier d'exemple => vraie réponse */
    protected function reponses(): array
    {
        User::factory()->create(['prenom' => 'Awa', 'nom' => 'Dossou', 'email' => 'awa@example.com', 'telephone' => '0600000000', 'password' => 'password123']);

        $login = $this->appeler('POST', '/api/v1/auth/login', null, ['email' => 'awa@example.com', 'password' => 'password123', 'device_name' => 'ios-a1b2c3']);
        $token = $login->json('data.token');

        $devis = [
            'mode_livraison' => 'URGENTE', 'assurance' => true, 'valeur_declaree' => 500,
            'articles' => [
                ['categorie' => 'TELEPHONE', 'quantite' => 2, 'poids' => 0.6, 'description' => 'iPhone neufs'],
                ['categorie' => 'STANDARD', 'quantite' => 1, 'poids' => 10],
            ],
        ];

        $creation = $this->appeler('POST', '/api/v1/envois', $token, $devis + [
            'expediteur_ville' => 'Paris', 'expediteur_adresse' => '1 rue de la Paix', 'expediteur_code_postal' => '75001',
            'destinataire_nom' => 'Koffi Mensah', 'destinataire_telephone' => '+22997000000',
            'destinataire_adresse' => 'Haie Vive', 'destinataire_ville' => 'Cotonou',
            'description_contenu' => 'Téléphones et vêtements',
        ]);
        $id = $creation->json('data.id');

        return [
            'auth-login' => $login,
            'auth-me' => $this->appeler('GET', '/api/v1/auth/me', $token),
            'meta-tarifs' => $this->appeler('GET', '/api/v1/meta/tarifs'),
            'simulation' => $this->appeler('POST', '/api/v1/envois/simulation', $token, $devis),
            'envoi-creation' => $creation,
            'envois-liste' => $this->appeler('GET', '/api/v1/envois', $token),
            'envoi-detail' => $this->appeler('GET', "/api/v1/envois/{$id}", $token),
            'dashboard' => $this->appeler('GET', '/api/v1/dashboard', $token),
            'suivi-public' => $this->appeler('GET', '/api/v1/suivi/'.$creation->json('data.numero_suivi')),
            'profil-mise-a-jour' => $this->appeler('PUT', '/api/v1/profil', $token, ['prenom' => 'Awa', 'nom' => 'Dossou', 'email' => 'awa@example.com', 'telephone' => '0600000000']),
            // Champs aux messages français personnalisés : valeur_declaree obligatoire avec l'assurance, catégorie inconnue (clé « articles.0.categorie »).
            'erreur-validation' => $this->appeler('POST', '/api/v1/envois/simulation', $token, [
                'mode_livraison' => 'EXPRESS', 'assurance' => true, 'articles' => [['categorie' => 'INCONNUE', 'quantite' => 1, 'poids' => 1]],
            ]),
        ];
    }

    /** Structure d'une valeur : clés triées, valeurs scalaires remplacées par null, listes réduites à leur 1er élément. */
    private function structure(mixed $valeur, string $chemin = ''): mixed
    {
        if (! is_array($valeur)) {
            return null;
        }

        if ($valeur === []) {
            return [];
        }

        if (array_is_list($valeur)) {
            return [$this->structure($valeur[0], $chemin)];
        }

        if (in_array($chemin, self::CARTES, true)) {
            return ['*' => $this->structure(reset($valeur), $chemin.'.*')];
        }

        $cles = array_keys($valeur);
        sort($cles);

        $sortie = [];
        foreach ($cles as $cle) {
            $sortie[$cle] = $this->structure($valeur[$cle], $chemin === '' ? (string) $cle : $chemin.'.'.$cle);
        }

        return $sortie;
    }

    public function test_les_reponses_de_l_api_ont_exactement_la_structure_des_exemples(): void
    {
        if (! is_dir($this->dossier())) {
            $this->markTestSkipped('shared/contract introuvable (backend isolé du monorepo).');
        }

        foreach ($this->reponses() as $nom => $reponse) {
            $fichier = $this->dossier()."/{$nom}.json";
            $this->assertFileExists($fichier, "Exemple manquant : {$nom}.json");

            $exemple = json_decode(file_get_contents($fichier), true, flags: JSON_THROW_ON_ERROR);

            $this->assertSame(
                json_encode($this->structure($exemple)),
                json_encode($this->structure($reponse->json())),
                "La structure de la réponse « {$nom} » ne correspond plus à shared/contract/{$nom}.json",
            );
        }
    }

    public function test_aucun_exemple_orphelin_et_aucun_secret(): void
    {
        if (! is_dir($this->dossier())) {
            $this->markTestSkipped('shared/contract introuvable (backend isolé du monorepo).');
        }

        $attendus = array_map(fn ($n) => $n.'.json', array_keys($this->reponses()));
        $presents = array_map('basename', glob($this->dossier().'/*.json') ?: []);

        $this->assertEqualsCanonicalizing($attendus, $presents, 'Chaque exemple doit correspondre à une réponse testée.');

        foreach ($presents as $f) {
            $contenu = file_get_contents($this->dossier()."/{$f}");
            $this->assertDoesNotMatchRegularExpression('/\|[A-Za-z0-9]{40}/', $contenu, "{$f} contient un token d'apparence réelle");
            $this->assertStringNotContainsString('password', $contenu);
        }
    }
}
