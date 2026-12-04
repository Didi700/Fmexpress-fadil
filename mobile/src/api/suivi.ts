import type { SuiviPublic } from '@shared/suivi';

import type { ClientApi } from './client';
import { ErreurReponseInvalide } from './errors';

const estObjet = (v: unknown): v is Record<string, unknown> => typeof v === 'object' && v !== null && !Array.isArray(v);

/**
 * GET /suivi/{numero} (public, sans compte, limité à 20 requêtes par minute côté serveur). Un numéro invalide et
 * un numéro inconnu donnent exactement la même réponse 404 : l'application ne les distingue pas non plus.
 */
export async function lireSuiviPublic(client: ClientApi, numero: string, signal?: AbortSignal): Promise<SuiviPublic> {
  const { data } = await client.get<unknown>(`/suivi/${encodeURIComponent(numero)}`, { avecToken: false, signal });

  if (!estObjet(data) || typeof data.numero_suivi !== 'string' || typeof data.statut !== 'string' || !Array.isArray(data.timeline) || !Array.isArray(data.articles)) {
    throw new ErreurReponseInvalide();
  }

  return data as unknown as SuiviPublic;
}
