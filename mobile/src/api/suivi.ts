import type { SuiviPublic } from '@shared/suivi';

import type { ClientApi } from './client';

/** GET /suivi/{numero} (public, limité à 20 requêtes par minute côté serveur). */
export async function lireSuiviPublic(client: ClientApi, numero: string, signal?: AbortSignal): Promise<SuiviPublic> {
  const { data } = await client.get<SuiviPublic>(`/suivi/${encodeURIComponent(numero)}`, { avecToken: false, signal });

  return data;
}
