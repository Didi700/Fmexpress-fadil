import type { Dashboard } from '@shared/envoi';

import type { ClientApi } from './client';
import { ErreurReponseInvalide } from './errors';

const estObjet = (v: unknown): v is Record<string, unknown> => typeof v === 'object' && v !== null && !Array.isArray(v);
const estNombre = (v: unknown): v is number => typeof v === 'number' && Number.isFinite(v);

/**
 * GET /dashboard : statistiques et 10 derniers envois du client connecté. Les montants sont CEUX DU SERVEUR
 * (total_depense exclut les envois annulés) : l'application les affiche, sans jamais les recalculer.
 */
export async function lireDashboard(client: ClientApi, signal?: AbortSignal): Promise<Dashboard> {
  const { data } = await client.get<unknown>('/dashboard', { signal });

  if (!estObjet(data) || !estObjet(data.stats) || !Array.isArray(data.derniers_envois)) throw new ErreurReponseInvalide();

  const { total_envois, en_cours, livres, total_depense } = data.stats;

  if (![total_envois, en_cours, livres, total_depense].every(estNombre)) throw new ErreurReponseInvalide();

  const envoisValides = data.derniers_envois.every(
    (e) => estObjet(e) && typeof e.id === 'number' && typeof e.numero_suivi === 'string' && typeof e.statut === 'string' && estNombre(e.prix_total),
  );

  if (!envoisValides) throw new ErreurReponseInvalide();

  return data as unknown as Dashboard;
}
