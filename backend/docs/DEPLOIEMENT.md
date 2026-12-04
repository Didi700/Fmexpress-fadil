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
- [ ] SUPPRIMER les comptes de test : `admin.test@example.com`, `superadmin.test@example.com`,
      `test.api@example.com`, `client.test@example.com` (et leurs tokens). Vérifier qu'il ne reste aucun compte `@example.com`.
- [ ] Créer les vrais administrateurs avec `php artisan admin:create`
      (mot de passe saisi en interactif). Le seeder ne s'exécute qu'en `APP_ENV=local`.

- [ ] « Mot de passe oublié » : NON implémenté (aucun endpoint ni envoi d'e-mail). Un client qui perd son mot de passe
      est bloqué : prévoir une procédure manuelle (un admin ne peut pas réinitialiser un mot de passe via l'API) ou
      développer la fonction (service d'e-mail + jeton à usage unique) avant l'ouverture au public.

## Base de données
- [ ] `mysqldump` avant chaque série de migrations, puis `php artisan migrate`.
- [ ] Tester les statistiques admin sur **MySQL** et sur **PostgreSQL** (les tests automatiques
      ne couvrent que SQLite).

## Tâches planifiées
- [ ] Cron `* * * * * cd /chemin/backend && php artisan schedule:run >> /dev/null 2>&1`
      (purge quotidienne à 03:15 : `activity:purge`, conservation 90 jours = `fmexpress.activite.retention_jours`).
      Vérifier : `php artisan schedule:list`. Purge manuelle : `php artisan activity:purge --days=90`.
- [ ] LIMITE de la règle d'alerte n°2 (connexion admin depuis une IP ou un pays jamais vu) : « jamais vu » se juge
      sur le journal CONSERVÉ. Après la purge à 90 jours, un admin inactif depuis plus longtemps repasse pour une
      « première connexion » : aucune alerte n'est alors émise. Allonger `fmexpress.activite.retention_jours` si besoin.
- [ ] Migration `add_occurrences_to_activity_logs_table` (compteur des refus dédoublonnés, alertes 403).

## Géolocalisation des IP (DB-IP City Lite)
- [ ] Installer la base après chaque déploiement : `php artisan geoip:update --accept-license`
      (fichier d'environ 120 Mo, `storage/app/geoip/dbip-city-lite.mmdb`, ignoré par git).
      Sans base, l'application fonctionne : les lignes du journal sont simplement marquées `INDISPONIBLE`.
- [ ] AVANT LA MISE EN PRODUCTION : lire les CGU de DB-IP (https://db-ip.com/tos.php) et la licence
      CC BY 4.0 (https://creativecommons.org/licenses/by/4.0/). L'usage commercial de la base Lite n'a PAS été
      vérifié (les pages publiques ne le précisent pas).
- [ ] Le dossier `storage/app/geoip/` doit PERSISTER (volume Docker / disque persistant) ; sinon la base
      est perdue à chaque redéploiement. Variable optionnelle : `GEOIP_DATABASE_PATH`.
- [ ] Planifier `geoip:update` chaque mois (cron ou scheduler). DB-IP publie un fichier par mois : cron `php artisan geoip:update --accept-license`
      (la commande vérifie le fichier avant de remplacer l'ancien ; l'ancien reste en `.precedent`).
- [ ] ATTRIBUTION OBLIGATOIRE (licence CC BY 4.0) : afficher « IP Geolocation by DB-IP » avec un lien vers
      https://db-ip.com partout où un pays ou une ville est affiché (web ET mobile).
      Présenter la ville comme APPROXIMATIVE.
- [ ] `GEOIP_ENABLED=false` pour désactiver la fonction.

## Juridique
- [ ] Mentionner dans la politique de confidentialité que les journaux de sécurité (dont l'adresse IP)
      sont conservés 90 jours puis purgés.
- [ ] Mentionner la géolocalisation approximative des IP (base hors ligne, aucune IP envoyée à un tiers).
