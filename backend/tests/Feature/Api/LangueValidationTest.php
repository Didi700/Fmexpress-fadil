<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Validation\ConditionalRules;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Aucune réponse 422 ne doit contenir une clé brute (« validation.required ») ni un message anglais :
 * chaque règle utilisée par une FormRequest de l'API doit avoir un message français lisible.
 */
class LangueValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = User::factory()->create(['email' => 'existant@example.com']);
    }

    /** @return list<class-string<FormRequest>> */
    private function requests(): array
    {
        $racine = app_path('Http/Requests/Api');
        $classes = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS)) as $fichier) {
            if ($fichier->getExtension() !== 'php') {
                continue;
            }

            $relatif = substr($fichier->getPathname(), strlen(app_path()) + 1, -4);
            $classes[] = 'App\\'.str_replace('/', '\\', $relatif);
        }

        sort($classes);
        $this->assertGreaterThanOrEqual(14, count($classes), 'FormRequests introuvables.');

        return $classes;
    }

    private function creer(string $classe, array $donnees = []): FormRequest
    {
        $request = $classe::create('/test', 'POST', $donnees);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $this->client);

        return $request;
    }

    /** @return array<string, list<string>> */
    private function erreurs(string $classe, array $donnees): array
    {
        try {
            $this->creer($classe, $donnees)->validateResolved();
        } catch (ValidationException $e) {
            return $e->errors();
        } catch (AuthorizationException) {
            $this->fail("{$classe} : autorisation refusée pour un client (jeu de test invalide).");
        }

        return [];
    }

    private function assertMessageFrancais(string $message, string $contexte): void
    {
        $this->assertStringNotContainsString('validation.', $message, "Clé brute dans : {$contexte}");
        $this->assertDoesNotMatchRegularExpression('/^[a-z_]+(\.[a-z_*0-9]+)+$/', $message, "Clé brute dans : {$contexte}");
        $this->assertDoesNotMatchRegularExpression('/\b(The|field|must|required|invalid|selected|may not|greater than|less than|at least|characters)\b/', $message, "Message anglais dans : {$contexte} → {$message}");
        $this->assertGreaterThan(8, mb_strlen($message), "Message trop court dans : {$contexte}");
    }

    // ---------- Configuration ----------

    public function test_la_locale_par_defaut_est_le_francais(): void
    {
        $this->assertSame('fr', config('app.locale'));
        $this->assertSame('fr', config('app.fallback_locale'));

        $exemple = file_get_contents(base_path('.env.example'));
        $this->assertMatchesRegularExpression('/^APP_LOCALE=fr$/m', $exemple);
        $this->assertMatchesRegularExpression('/^APP_FALLBACK_LOCALE=fr$/m', $exemple);
    }

    // ---------- Chaque règle utilisée a un message ----------

    public function test_chaque_regle_utilisee_par_les_form_requests_a_un_message_francais(): void
    {
        $regles = [];

        foreach ($this->requests() as $classe) {
            foreach ($this->creer($classe)->rules() as $champ => $liste) {
                foreach ((array) $liste as $regle) {
                    if ($regle instanceof ConditionalRules || $regle instanceof \Closure) {
                        continue;   // règles conditionnelles et closures : leurs messages sont écrits dans le code
                    }

                    if (is_string($regle) || $regle instanceof \Stringable) {
                        $nom = explode(':', (string) $regle)[0];

                        // Rule::requiredIf() se convertit en '' quand sa condition est fausse : c'est la règle « required ».
                        $regles[$nom === '' && ! is_string($regle) ? 'required' : $nom][] = "{$classe}::{$champ}";
                    }
                }
            }
        }

        $this->assertNotEmpty($regles);
        $sansMessage = ['nullable', 'sometimes', 'bail'];

        foreach ($regles as $nom => $origines) {
            if (in_array($nom, $sansMessage, true)) {
                continue;
            }

            $traduction = trans("validation.{$nom}");
            $this->assertNotSame("validation.{$nom}", $traduction, "Règle « {$nom} » sans message (ex. {$origines[0]})");

            foreach ((array) $traduction as $variante => $texte) {
                $this->assertMessageFrancais((string) $texte, "validation.{$nom}.{$variante}");
            }
        }

        // Garde-fou : on couvre bien les règles réellement employées.
        foreach (['required', 'string', 'max', 'min', 'email', 'confirmed', 'in', 'integer', 'numeric', 'unique', 'date_format', 'after_or_equal', 'array', 'ip', 'size', 'alpha'] as $attendue) {
            $this->assertArrayHasKey($attendue, $regles, "Règle « {$attendue} » plus utilisée : mettre à jour le test ?");
        }
    }

    // ---------- Chaque FormRequest, avec des données invalides de toute sorte ----------

    public function test_aucune_erreur_422_ne_contient_de_cle_brute_ni_de_texte_anglais(): void
    {
        $valeurs = ['', str_repeat('é', 600), -5, 0, 'zzz', ['x' => 1], 99999, 'pas-un-email', '2026-13-45', '999.999.1.1', 'existant@example.com', 1.5, true];
        $verifies = 0;

        foreach ($this->requests() as $classe) {
            $champs = array_keys($this->creer($classe)->rules());

            $jeux = [[]];
            foreach ($champs as $champ) {
                foreach ($valeurs as $valeur) {
                    $jeux[] = Arr::undot([str_replace('*', '0', $champ) => $valeur]);
                }
            }

            // Combinaisons que des valeurs isolées ne déclenchent pas.
            $jeux[] = ['password' => 'unmotdepasse1', 'password_confirmation' => 'autre'];
            $jeux[] = ['date_debut' => '2026-03-10', 'date_fin' => '2026-03-01'];
            $jeux[] = ['assurance' => true, 'valeur_declaree' => 0, 'mode_livraison' => 'EXPRESS', 'articles' => [['categorie' => 'STANDARD', 'quantite' => 1, 'poids' => 1]]];
            $jeux[] = ['articles' => [['categorie' => 'STANDARD']]];

            foreach ($jeux as $donnees) {
                foreach ($this->erreurs($classe, $donnees) as $champ => $messages) {
                    foreach ($messages as $message) {
                        $this->assertMessageFrancais($message, "{$classe} [{$champ}]");
                        $verifies++;
                    }
                }
            }
        }

        $this->assertGreaterThan(500, $verifies, 'Le test ne vérifie presque rien : jeux de données insuffisants.');
    }

    // ---------- Réponses HTTP réelles ----------

    public function test_reponse_422_reelle_avec_champs_imbriques(): void
    {
        Sanctum::actingAs($this->client);

        $r = $this->postJson('/api/v1/envois/simulation', ['articles' => [['categorie' => 'STANDARD', 'quantite' => 1]]])->assertStatus(422);

        $erreurs = $r->json('errors');   // clés à points (« articles.0.poids ») : pas de notation pointée pour y accéder

        $this->assertSame(['Le champ mode de livraison est obligatoire.'], $erreurs['mode_livraison']);
        $this->assertSame(['Le champ poids de l\'article 1 est obligatoire.'], $erreurs['articles.0.poids']);
    }

    public function test_validation_en_ligne_d_un_controleur_est_aussi_en_francais(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $r = $this->getJson('/api/v1/admin/security/alerts?heures=0')->assertStatus(422);

        $this->assertSame(['Le champ période (heures) doit être supérieur ou égal à 1.'], $r->json('errors.heures'));
    }

    public function test_valeur_blanche_en_http_n_est_pas_une_erreur_serveur(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        // Les espaces seuls sont convertis en null par le middleware avant la validation.
        $this->getJson('/api/v1/admin/statistiques?mois_debut=%20%20%20&mois_fin=%20')->assertOk();
    }

    public function test_messages_personnalises_existants_inchanges(): void
    {
        $r = $this->postJson('/api/v1/auth/register', ['prenom' => 'A', 'nom' => 'B', 'email' => 'a@b.fr', 'password' => 'court', 'password_confirmation' => 'court'])->assertStatus(422);

        $this->assertSame(['Le mot de passe doit contenir au moins 8 caractères.'], $r->json('errors.password'));
    }
}
