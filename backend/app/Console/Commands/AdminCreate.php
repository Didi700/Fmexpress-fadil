<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AdminUserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class AdminCreate extends Command
{
    protected $signature = 'admin:create';

    protected $description = 'Crée un administrateur (le mot de passe est saisi en interactif, jamais en argument)';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Cette commande doit être lancée en mode interactif (le mot de passe ne se passe jamais en argument).');

            return self::FAILURE;
        }

        $prenom = trim((string) $this->ask('Prénom'));
        $nom = trim((string) $this->ask('Nom'));
        $email = mb_strtolower(trim((string) $this->ask('Adresse e-mail')));
        $role = $this->choice('Rôle', ['ADMIN', 'SUPER_ADMIN'], 'ADMIN');
        $password = (string) $this->secret('Mot de passe (8 caractères minimum)');
        $confirmation = (string) $this->secret('Confirmez le mot de passe');

        $validator = Validator::make(
            compact('prenom', 'nom', 'email', 'password') + ['password_confirmation' => $confirmation],
            [
                'prenom' => ['required', 'string', 'max:255'],
                'nom' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            ],
            [
                'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
                'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
            ],
        );

        $existant = User::withTrashed()->where('email', $email)->first();
        if ($existant) {
            $validator->after(fn ($v) => $v->errors()->add(
                'email',
                $existant->trashed()
                    ? 'Cet e-mail appartient à un compte supprimé : il reste réservé.'
                    : 'Cette adresse e-mail est déjà utilisée.'
            ));
        }

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }

        // Mot de passe en clair : il est hashé par le cast `hashed` du modèle (dans le service).
        app(AdminUserService::class)->creer(compact('prenom', 'nom', 'email', 'password', 'role'), null, 'cli');

        $this->info("Compte {$role} créé pour {$email}.");

        return self::SUCCESS;
    }
}
