# Checklist « avant déploiement » — FM EXPRESS (backend)

Cette liste se complète au fil des phases. Cocher chaque point avant une mise en production.

## Configuration
- [ ] `TRUSTED_PROXIES` renseigné dans `.env` (liste d'IP du proxy, ou `*` uniquement si l'application
      n'est joignable qu'à travers le proxy). Sans cela, l'IP vue est celle du proxy : le limiteur de
      connexion et le journal de sécurité sont faussés.
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` définie.
- [ ] `SANCTUM_TOKEN_EXPIRATION` vérifié (43200 minutes = 30 jours par défaut).

## Docker
- [ ] `dockerfile` : ajouter les extensions `pdo_mysql` et `pdo_pgsql` (le fichier est en PHP 8.4,
      mais n'installe pas encore les extensions de base de données).

## Comptes
- [ ] Supprimer ou changer le mot de passe des comptes issus de l'ancien seeder
      (anciens comptes avec le mot de passe `password`, dont l'ancien super admin).
- [ ] Créer les vrais administrateurs avec `php artisan admin:create`
      (mot de passe saisi en interactif). Le seeder ne s'exécute qu'en `APP_ENV=local`.

## Base de données
- [ ] `mysqldump` avant chaque série de migrations, puis `php artisan migrate`.
- [ ] Tester les statistiques admin sur **MySQL** et sur **PostgreSQL** (les tests automatiques
      ne couvrent que SQLite).

## Tâches planifiées
- [ ] Cron `* * * * * cd /chemin/backend && php artisan schedule:run` (purge du journal d'activité).

## Juridique
- [ ] Mentionner dans la politique de confidentialité que les journaux de sécurité (dont l'adresse IP)
      sont conservés 90 jours puis purgés.
