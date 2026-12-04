/**
 * Vérification, À LA COMPILATION (tsc), que les exemples de `shared/contract/*.json` respectent les types.
 * Deux contrôles par exemple :
 *  1. le JSON est assignable au type (champ manquant ou de mauvais type → erreur) ;
 *  2. le JSON et le type ont EXACTEMENT les mêmes clés (champ en trop d'un côté ou de l'autre → erreur).
 * L'autre moitié du contrat (API réelle ⟷ exemples) est vérifiée par ContratApiTest (PHPUnit).
 * Ce fichier ne contient aucun code exécuté par l'application.
 */
import type { ApiFailure, ApiSuccess } from './api';
import type { Dashboard, Envoi, EnvoiDetail, EnvoisListe } from './envoi';
import type { Devis } from './devis';
import type { MetaTarifs } from './meta';
import type { SuiviPublic } from './suivi';
import type { AuthPayload, User } from './user';

import authLogin from '../contract/auth-login.json';
import authMe from '../contract/auth-me.json';
import dashboard from '../contract/dashboard.json';
import envoiCreation from '../contract/envoi-creation.json';
import envoiDetail from '../contract/envoi-detail.json';
import envoisListe from '../contract/envois-liste.json';
import erreurValidation from '../contract/erreur-validation.json';
import metaTarifs from '../contract/meta-tarifs.json';
import profilMiseAJour from '../contract/profil-mise-a-jour.json';
import simulation from '../contract/simulation.json';
import suiviPublic from '../contract/suivi-public.json';

/** Un import JSON élargit les littéraux (« CLIENT » devient string) : on élargit le type de la même façon. */
type Elargi<T> = T extends string
  ? string
  : T extends number
    ? number
    : T extends boolean
      ? boolean
      : T extends null | undefined
        ? T
        : T extends readonly (infer U)[]
          ? Elargi<U>[]
          : { [K in keyof T]: Elargi<T[K]> };

/** Chemins de clés (« data.user.id »), listes réduites à leur élément. */
type Cles<T, P extends string = ''> = T extends readonly (infer U)[]
  ? Cles<U, P>
  : T extends object
    ? { [K in keyof T & string]-?: `${P}${K}` | Cles<NonNullable<T[K]>, `${P}${K}.`> }[keyof T & string]
    : never;

type Identique<A, B> = [A] extends [B] ? ([B] extends [A] ? true : false) : false;

/** `verifier<Type>()(json)` : erreur de compilation si le JSON ne correspond pas au type. */
const verifier =
  <T>() =>
  <J extends Elargi<T>>(json: J, ..._cles: Identique<Cles<J>, Cles<T>> extends true ? [] : ['Les clés du JSON et du type diffèrent']): J =>
    json;

export const contrats = {
  'auth-login': verifier<ApiSuccess<AuthPayload>>()(authLogin),
  'auth-me': verifier<ApiSuccess<User>>()(authMe),
  dashboard: verifier<ApiSuccess<Dashboard>>()(dashboard),
  'envoi-creation': verifier<ApiSuccess<Envoi>>()(envoiCreation),
  'envoi-detail': verifier<ApiSuccess<EnvoiDetail>>()(envoiDetail),
  'envois-liste': verifier<ApiSuccess<EnvoisListe>>()(envoisListe),
  'meta-tarifs': verifier<ApiSuccess<MetaTarifs>>()(metaTarifs),
  'profil-mise-a-jour': verifier<ApiSuccess<User>>()(profilMiseAJour),
  simulation: verifier<ApiSuccess<Devis>>()(simulation),
  'suivi-public': verifier<ApiSuccess<SuiviPublic>>()(suiviPublic),
  // Les clés de `errors` dépendent des champs en erreur : on vérifie seulement l'assignabilité.
  'erreur-validation': erreurValidation satisfies Elargi<ApiFailure>,
} as const;
