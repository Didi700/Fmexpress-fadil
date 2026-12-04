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
npm test                  # Jest : URL, thème, composants, contrat API, garde-fous d'architecture
npx expo-doctor           # cohérence des versions Expo
npm audit                 # avis de sécurité (voir ci-dessous)
```

## Architecture
```
app/            routes Expo Router (écrans)
src/config/     lecture et validation de la configuration (URL de l'API)
src/theme/      couleurs (drapeaux France/Bénin), espacements
src/components/ composants réutilisables
__tests__/      tests Jest (dont garde-fous d'architecture)
../shared/types types TypeScript de l'API (types uniquement, aucun code exécuté)
../shared/contract exemples JSON de réponses, vérifiés par tsc ET par PHPUnit (ContratApiTest)
```
Règles tenues par des tests (`__tests__/architecture`) : **aucun calcul de prix** dans l'app (le prix vient de
`POST /envois/simulation`), jamais d'AsyncStorage pour le token, aucun `console.*`, aucune adresse d'API en dur,
imports `@shared` en `import type` uniquement, aucun secret apparent.

Les erreurs 422 de l'API ont des clés **avec points** (`articles.0.poids`) : ce sont des clés littérales, jamais
un chemin (test : `__tests__/shared/contract.test.ts`).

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
