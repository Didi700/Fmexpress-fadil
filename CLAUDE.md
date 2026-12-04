# FM EXPRESS — Contexte projet

## Objectif
Plateforme d'envoi de colis France ⟷ Bénin (Fadil + son frère Mazid).
Identité : "The Bridge of Nations", sous-titre "FRANCE ⟷ BÉNIN", couleurs des drapeaux
France (bleu/blanc/rouge) et Bénin (vert/jaune/rouge), dégradé bleu → vert.

## Langue et façon de travailler
- Tout est en FRANÇAIS : interface, commentaires, documentation, messages d'erreur.
- Travail PHASE PAR PHASE : à la fin de chaque phase, résume, liste les fichiers modifiés,
  explique comment tester, puis ATTENDS MA VALIDATION.
- Réponses concises, étapes claires. Pas de gros blocs de code d'un coup.
- Reste dans mes compétences : Laravel, MySQL, React, JavaScript. Pas de techno exotique.
- GIT : seules les commandes en LECTURE SEULE sont autorisées (status, log, show, diff).
  Toutes les autres sont interdites. Je gère les commits moi-même.
- BASE DE DONNÉES : n'exécute AUCUNE commande qui se connecte à ma base (migrate, migrate --pretend,
  tinker, db:*, seed, etc.). Donne-moi la commande, je la lance moi-même. Les tests PHPUnit sur
  SQLite en mémoire sont autorisés.

## Architecture
- MONOREPO. Laravel 12 (PHP 8.4) est dans `backend/` (artisan, composer.json, .env, phpunit.xml,
  dockerfile y sont). La racine ne contient plus de code Laravel : seulement `.git`, `CLAUDE.md`,
  `backend/`, `shared/types/` (vide, types TS partagés à venir), `tests-placeholder/` (vide),
  ainsi que `.env`/`.env.example`/`.gitignore` hérités (copies de ceux de `backend/`, à nettoyer).
  Toutes les commandes (artisan, composer, phpunit) se lancent depuis `backend/`.
- État de `backend/` : squelette API déjà présent mais NON branché (non vérifié, jamais exécuté,
  pas de `vendor/`) : `app/Http/Controllers/Api/V1/*`, FormRequests, Resources, `EnvoiPolicy`,
  `Services/{Pricing,Tracking,Envoi}Service`, `Support/ApiResponse`, `config/fmexpress.php`.
  Manquent : `routes/api.php`, laravel/sanctum dans composer.json, enregistrement de l'API dans
  `bootstrap/app.php` (qui référence encore `AdminMiddleware` supprimé), table `personal_access_tokens`,
  tests API (les tests actuels sont ceux de Breeze, obsolètes).
- Ancien monolithe Blade : supprimé du working tree (git le voit comme « D »), historique git conservé.
- Cible : API `/api/v1` (Sanctum, tokens) + `/mobile` (React Native Expo, TypeScript)
  + `/web` (React + Vite + Tailwind + Recharts). Priorité : le MOBILE d'abord.
- Réponses API JSON uniformes : { success, data, message, errors }.
- Logique métier dans des Services (PricingService, TrackingService), pas dans les contrôleurs.
- FormRequests, Policies, API Resources.
- Doit fonctionner en MySQL ET PostgreSQL (détecter le driver pour YEAR()/EXTRACT).

## Données
Tables : users (prenom, nom, email, telephone, role), envois, lignes_envoi, envoi_logs.
Table logs_actions_admin = à supprimer (nouvelle migration). Logs unifiés sur envoi_logs.
Rôles : CLIENT, ADMIN, SUPER_ADMIN (seul SUPER_ADMIN gère les admins).

## Règles métier
- statut : EN_ATTENTE_CONFIRMATION, CONFIRMEE, RECUPERE, EN_PREPARATION, EN_TRANSIT,
  ARRIVE_BENIN, EN_LIVRAISON, LIVRE, ANNULEE
- statut_paiement : EN_ATTENTE, PAYE, REMBOURSE (modifié par l'admin uniquement)
- mode_livraison : EXPRESS (x1, 7-10 j), URGENTE (x1,5, 3-5 j)
- assurance : 2 % de la valeur déclarée
- numéro de suivi : FM + AAAA + MM + 4 chiffres (12 caractères), unique, sans race condition
- tarifs (à mettre dans config/fmexpress.php) :
  forfait/unité : TELEPHONE 60, MONTRE 40, ECOUTEURS 45, APPAREIL_PHOTO 100
  au kg : ORDINATEUR_PORTABLE 35, ORDINATEUR_BUREAU 40, CONSOLE_JEU 40, STANDARD 15, DOCUMENT 10

## Décisions prises
- Le prix est TOUJOURS recalculé côté serveur (jamais confiance aux prix du client).
- Ne pas recalculer les prix des anciens envois.
- Mot de passe : 8 caractères minimum pour les nouveaux comptes.
- Photos/dimensions : colonnes gardées en nullable, hors API v1.
- Suivi public : ne jamais exposer email client, identité admin, téléphone ni adresse complète
  du destinataire. Rate limiting 20/min.
- Seeder : mots de passe de test seulement si APP_ENV=local.
- Ne pas passer le mot de passe déjà hashé au modèle (cast `hashed`).

## Avancement
- Laravel est dans `backend/` (toutes les commandes artisan/composer/phpunit s'y lancent).
- Le MOBILE (Expo) est prioritaire sur le web (React).
- Phase 0 (audit) : faite et validée.
- Phase 1 (API client /api/v1, auth Sanctum, suivi public, PricingService, tests) : TERMINÉE et validée
  (54 tests OK, testée sur la vraie base, dépendances Composer à jour, 0 avis de sécurité).
- Phase 2 (API admin + journal d'activité de sécurité) : TERMINÉE et validée (sous-étapes 2.1 à 2.8 :
  dashboard, envois, clients, statistiques, gestion des admins, journal d'activité `activity_logs`,
  géolocalisation DB-IP Lite hors ligne, consultation du journal, alertes, révocation de tokens, purge).
  Tests : 263+ OK sur SQLite en mémoire. Règles à retenir : seul SUPER_ADMIN consulte le journal et les
  alertes et gère les admins ; un ADMIN ne gère les tokens que des CLIENTS ; une alerte est une information,
  jamais un blocage ; attribution « IP Geolocation by DB-IP » (https://db-ip.com) obligatoire partout où
  pays/ville s'affichent ; avant la prod, suivre `backend/docs/DEPLOIEMENT.md`.
- Phase 3 (mobile Expo CLIENT, dossier `/mobile`, SDK 58, Node 22) : 3.0 (Retry-After + contrat `shared/contract`) et
  3.0b (messages 422 en français, `lang/fr`) validées ; 3.1 (socle : Expo Router, thème, URL, types partagés,
  tests) validée ; 3.2 (client d'API unique, erreurs typées, MetaContext) validée et testée sur iPhone ;
  3.3 (connexion, inscription, Keychain, gardes de navigation, 401/expiration, refus des comptes ADMIN) validée et
  testée sur iPhone ; indicateurs de debug retirés ; 3.4 (accueil/dashboard + suivi public par numéro) réalisée, en
  attente de validation. Toute montée de version de dépendance est PROPOSÉE avant d'être appliquée. Contraintes : iPhone + Expo Go, URL API dans `EXPO_PUBLIC_API_URL`,
  token dans expo-secure-store, aucun calcul de prix dans l'app (devis = POST /envois/simulation), aucune
  dépendance payante, types partagés dans `/shared/types`. Suite : 3.5 envois, 3.6 création d'envoi, 3.7 profil + finitions.
- Puis mobile admin, web React, finitions.
