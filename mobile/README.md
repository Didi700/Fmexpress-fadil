# FM EXPRESS — application mobile (client)

Application React Native (Expo SDK 58, TypeScript strict) pour envoyer des colis France ⟷ Bénin.
Elle consomme l'API Laravel `/api/v1` (dossier `../backend`). Interface en français.

## Prérequis
- Node **22.13 ou plus** (exigé par le SDK 58 ; testé avec v22.23.5).
- Application **Expo Go** (App Store) compatible SDK 58, sur un iPhone.
- Un compte Expo **gratuit** : Expo CLI et Expo Go doivent être connectés au même compte
  (`npx expo login` — à saisir par vous-même, jamais dans un fichier du projet).

## Configuration
```zsh
cp .env.example .env     # puis adapter l'adresse IP du Mac
```
| Variable | Rôle |
|---|---|
| `EXPO_PUBLIC_API_URL` | URL de base de l'API. HTTP accepté en développement, **HTTPS obligatoire en production**. |

Les variables `EXPO_PUBLIC_*` sont **incluses dans l'application** : jamais de secret dedans.
`.env` est ignoré par git. Après modification : recharger l'app dans Expo Go ou `npm run start:propre`.

## Tester sur l'iPhone (Expo Go)
```zsh
# Terminal 1 — l'API, accessible sur le réseau local
cd ~/dev/fmexpress/backend && php artisan serve --host=0.0.0.0 --port=8000

# Terminal 2 — l'application
cd ~/dev/fmexpress/mobile
npx expo login            # une seule fois, vous-même
npm run start:propre      # = expo start --clear ; affiche un QR code
```
Scanner le QR code avec l'appareil photo de l'iPhone (même Wi-Fi que le Mac, sans isolation des appareils),
ouvrir dans Expo Go, accepter l'accès au « réseau local ».

## Vérifications automatiques
```zsh
npm run typecheck         # TypeScript strict (app, tests, types partagés, exemples du contrat)
npm test                  # Jest unitaires (jest-expo) PUIS tests réseau contre un vrai serveur HTTP local
npm run test:reseau       # seulement les tests réseau (environnement Node pur, vrai fetch)
npx expo-doctor           # cohérence des versions Expo
npm audit                 # avis de sécurité (voir ci-dessous)
```

## Architecture
```
app/            routes Expo Router (écrans)
src/api/        client d'API UNIQUE (client.ts), erreurs typées (errors.ts), pont d'authentification (session.ts),
                référentiels /meta/tarifs sans tarifs (meta.ts), suivi public (suivi.ts)
src/hooks/      useRequete : chargement / erreur / réessayer, annulation des requêtes périmées
src/meta/       MetaProvider + useMeta : libellés de /meta/tarifs chargés une fois
src/config/     lecture et validation de la configuration (URL de l'API)
src/theme/      couleurs (drapeaux France/Bénin), espacements
src/components/ composants réutilisables
__tests__/      tests Jest ; __tests__/reseau = tests contre un vrai serveur HTTP (jest.reseau.config.js)
../shared/types types TypeScript de l'API (types uniquement, aucun code exécuté)
../shared/contract exemples JSON de réponses, vérifiés par tsc ET par PHPUnit (ContratApiTest)
```

## Client d'API (`src/api`)
- Tout appel réseau passe par `clientApi()` ; `fetch` n'est appelé que dans `client.ts` (test d'architecture).
- Enveloppe `{ success, message, data, errors }` déballée : `const { data, message } = await client.get<T>('/chemin')`.
- Erreurs typées (toutes des `ErreurApi` avec un `genre` et un message FRANÇAIS) :
  `ErreurValidation` (422, `champs` par nom de champ SERVEUR), `ErreurLimite` (429, `attenteSecondes` lu dans
  `Retry-After`, null s'il est absent), `ErreurAuthentification` (401), `ErreurAcces` (403), `ErreurIntrouvable` (404),
  `ErreurServeur` (5xx, message générique : le texte du serveur n'est jamais repris), `ErreurReseau`, `ErreurDelai`
  (15 s par défaut), `ErreurAnnulee` (à ignorer), `ErreurReponseInvalide`.
- 401 : sur une requête authentifiée, `session.surNonAuthentifie()` est appelé (l'authentification, étape 3.3, y
  branchera le retour à l'écran de connexion). Sur une route publique (`avecToken: false`, ex. connexion), un 401
  signifie « identifiants refusés » et n'invalide aucune session.
- Aucune erreur ni aucun journal ne contient d'URL, de token, de mot de passe ni de corps de réponse.
- **Clés 422 à points** : `champs['articles.0.poids']` est une clé LITTÉRALE, jamais un chemin (pas de `split('.')`).

Règles tenues par des tests (`__tests__/architecture`) : **aucun calcul de prix** dans l'app (le prix vient de
`POST /envois/simulation`), jamais d'AsyncStorage pour le token, aucun `console.*`, aucune adresse d'API en dur,
imports `@shared` en `import type` uniquement, aucun secret apparent.

Les erreurs 422 de l'API ont des clés **avec points** (`articles.0.poids`) : ce sont des clés littérales, jamais
un chemin (test : `__tests__/shared/contract.test.ts`).

## Authentification (`src/auth`, `app/(public)`, `app/(app)`)
- **Navigation protégée** (`src/navigation/Racine.tsx`, `Stack.Protected`) : `(public)` = connexion et inscription,
  accessibles seulement hors connexion ; `(app)` = écrans connectés, accessibles seulement session validée.
  Pendant la vérification au démarrage, un écran de chargement s'affiche (aucun écran métier monté).
- **Token** : uniquement dans le Keychain iOS (`expo-secure-store`, accessible appareil déverrouillé, non migré vers
  un autre appareil) et dans une variable mémoire non réactive. Jamais dans l'état React, jamais dans AsyncStorage.
- **Démarrage** : le Keychain iOS peut garder le token après désinstallation → il est TOUJOURS validé par
  `GET /auth/me`. 401 : retour à la connexion (« Votre session a expiré »). Réseau coupé : écran « Impossible de
  vérifier votre session » (Réessayer / autre compte), sans ouvrir ni effacer la session.
- **Expiration (30 jours)** : date `expires_at` mémorisée ; vérifiée avant chaque requête (aucune requête avec un token
  périmé). Un 401 en cours d'usage ramène aussi à la connexion (une seule déconnexion même si plusieurs 401 arrivent).
- **Comptes ADMIN / SUPER_ADMIN refusés** : le token reçu est révoqué (`POST /auth/logout`, une nouvelle tentative en cas
  d'échec) AVANT le refus ; rien n'est stocké.
- **device_name** : `ios-` + 8 caractères aléatoires (aucune donnée personnelle), conservé dans le Keychain.
- **Mot de passe** : champ masqué (bouton Afficher/Masquer), sans correction ni suggestion du clavier ; jamais stocké,
  journalisé, ni mis dans l'état global ; vidé de l'écran après chaque envoi. 429 : compte à rebours basé sur
  `Retry-After`, bouton désactivé pendant l'attente.
- **Limite connue** : si la révocation du token d'un compte ADMIN échoue deux fois (réseau coupé juste après la
  connexion), ce token reste valide côté serveur jusqu'à son expiration (il n'a jamais été conservé sur l'appareil).

## Accueil et suivi public (étape 3.4)
- **Accueil** (`src/features/accueil`) : `GET /dashboard` → 4 statistiques (envois, en cours, livrés, dépensé hors envois
  annulés) et les 10 derniers envois. Chargement, erreur avec « Réessayer », liste vide, tirer pour actualiser (une
  actualisation qui échoue conserve ce qui est affiché et le signale). Toucher un envoi ouvre son suivi.
- **Suivi public** (`src/features/suivi`, route `app/suivi.tsx`) : accessible connecté OU non (hors des groupes protégés),
  sans jamais envoyer de token. Saisie souple : « FM » + 8 à 12 chiffres, casse et espaces ignorés (même à l'intérieur,
  la forme nettoyée est envoyée). 404 générique (numéro mal formé et inconnu indiscernables). 429 : compte à rebours
  `Retry-After`, bouton ET touche « Rechercher » du clavier bloqués pendant l'attente (20 requêtes/minute côté serveur).
  Le nom du destinataire est affiché tel que renvoyé par l'API (déjà abrégé).
- **Aucun calcul de prix** : montants et totaux affichés tels que renvoyés (formatage `Intl` en euros uniquement). Garde-fou
  automatique : aucune arithmétique sur `prix_*`, `total_depense`, `valeur_declaree`.
- **Garde-fous de code** : aucun caractère invisible dans le code (espaces de largeur nulle, marques bidirectionnelles),
  aucune occurrence de « debug » dans `app/` et `src/`.

## Reanimated et Babel
`react-native-reanimated` / `react-native-worklets` / `react-native-gesture-handler` sont installés parce
qu'Expo Router 58 les exige (composant « drawer »), **mais l'application ne les utilise pas**. Aucun
`babel.config.js` n'est nécessaire : `babel-preset-expo` applique tout seul le plugin Worklets
(vérifié : une fonction `"worklet"` est bien transformée). Ne PAS ajouter `react-native-reanimated/plugin` à la main.
Versions épinglées sur celles du SDK 58 (Expo Go embarque ces modules natifs).

## Avis de sécurité `npm audit` (état au 04/12/2026)
20 vulnérabilités, **toutes de gravité modérée**, aucune élevée ni critique. Elles viennent de **deux bibliothèques**
(`glob` et `minimatch`) présentes dans des **outils de build et de test exécutés sur le Mac** (Node) — pas dans le code
embarqué dans l'application :

| Avis | Paquet | Nature |
|---|---|---|
| GHSA-g3hv-75wg-m249 | `minimatch` (>=7 <11.0.1) | déni de service par motifs de fichiers |
| GHSA-c859-jr93-m5j4 | `minimatch` (>=7.4 <=11.0.7) | `minimatch.escape()` ne correspond pas exactement à la saisie |
| GHSA-3g3m-2fjr-6pw4 | `glob` (>=9 <13.0.7) | contournement d'annulation, parcours de fichiers après délai |
| GHSA-qxr8-q827-836c | `glob` (>=13.0.5 <=14.0.5) | motifs `ignore` sans la limite d'expansion appliquée à `pattern` |

Ils touchent `expo` (via `@expo/fingerprint`) et `jest`. **Non corrigés volontairement** :
`npm audit fix --force` rétrograderait Expo au SDK 52 (changement cassant, incompatible avec Expo Go actuel).
**Ne jamais lancer `npm audit fix --force`.** À revoir à chaque mise à jour du SDK Expo ou de Jest.

## Mises à jour de dépendances
- 04/12/2026 : `expo` 58.1.0 → 58.1.1 et `expo-router` 58.0.33 → 58.0.34 (correctifs publiés le 02/12, exigés par
  `expo-doctor`). `expo-font` (~58.0.12) déclaré en direct : peer requis par `@expo/vector-icons`.
  `@types/node` ^22 (types de Node 22) déclaré en devDependency.
- Contrôle de cohérence à tout moment : `npx expo-doctor` doit afficher 20/20, `npx expo install --check` aucun écart.
