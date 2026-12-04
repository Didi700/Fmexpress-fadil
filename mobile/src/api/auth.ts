import type { AuthPayload, User } from '@shared/user';
import type { InscriptionSaisie, LoginSaisi } from '@shared/requetes';

import type { ClientApi } from './client';

/** Appels d'authentification. Le mot de passe n'est jamais conservé ici : il transite uniquement dans le corps. */

export async function seConnecter(client: ClientApi, saisie: LoginSaisi, signal?: AbortSignal): Promise<AuthPayload> {
  const { data } = await client.post<AuthPayload>('/auth/login', saisie, { avecToken: false, signal });

  return data;
}

export async function sInscrire(client: ClientApi, saisie: InscriptionSaisie, signal?: AbortSignal): Promise<AuthPayload> {
  const { data } = await client.post<AuthPayload>('/auth/register', saisie, { avecToken: false, signal });

  return data;
}

/** GET /auth/me avec le token de la session (un 401 déclenche le retour à la connexion). */
export async function lireMoi(client: ClientApi, signal?: AbortSignal): Promise<User> {
  const { data } = await client.get<User>('/auth/me', { signal });

  return data;
}

/** GET /auth/me avec un token précis (validation avant d'ouvrir la session). */
export async function lireMoiAvecJeton(client: ClientApi, jeton: string, signal?: AbortSignal): Promise<User> {
  const { data } = await client.get<User>('/auth/me', { jeton, signal });

  return data;
}

/** POST /auth/logout : révoque UN token précis côté serveur. */
export async function revoquerJeton(client: ClientApi, jeton: string, delaiMs = 8000): Promise<void> {
  await client.post<null>('/auth/logout', undefined, { jeton, delaiMs });
}
