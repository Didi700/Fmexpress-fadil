import type { MetaTarifs } from '@shared/meta';
import type { CategorieProduit, ModeLivraison, StatutEnvoi, StatutPaiement } from '@shared/referentiels';

import { IDENTITE_PAR_DEFAUT, type Identite } from '@/config/identite';

import type { ClientApi } from './client';
import { ErreurReponseInvalide } from './errors';

/**
 * Référentiels pour l'AFFICHAGE : libellés, délais, codes. Volontairement SANS aucun tarif : l'API renvoie
 * aussi des prix et des coefficients dans /meta/tarifs, mais ils sont écartés dès cette frontière, si bien
 * que le reste de l'application ne peut pas les utiliser pour calculer. Les prix viennent de
 * POST /envois/simulation.
 */
export interface Referentiels {
  identite: Identite;
  categories: Array<{ code: CategorieProduit; label: string; forfait: boolean }>;
  modes: Array<{ code: ModeLivraison; label: string; delai: string }>;
  statuts: Record<StatutEnvoi, string>;
  statutsPaiement: Record<StatutPaiement, string>;
}

const estObjet = (v: unknown): v is Record<string, unknown> => typeof v === 'object' && v !== null && !Array.isArray(v);

export function extraireReferentiels(meta: MetaTarifs): Referentiels {
  const categories = Object.entries(meta.categories) as Array<[CategorieProduit, MetaTarifs['categories'][CategorieProduit]]>;
  const modes = Object.entries(meta.modes_livraison) as Array<[ModeLivraison, MetaTarifs['modes_livraison'][ModeLivraison]]>;

  return {
    // Le nom d'affichage reste « FM EXPRESS » (l'API renvoie « FMEXPRESS ») ; slogan et sous-titre viennent de l'API.
    identite: {
      nom: IDENTITE_PAR_DEFAUT.nom,
      slogan: meta.identite?.slogan || IDENTITE_PAR_DEFAUT.slogan,
      sous_titre: meta.identite?.sous_titre || IDENTITE_PAR_DEFAUT.sous_titre,
    },
    categories: categories.map(([code, c]) => ({ code, label: c.label, forfait: c.forfait })),
    modes: modes.map(([code, m]) => ({ code, label: m.label, delai: m.delai })),
    statuts: { ...meta.statuts },
    statutsPaiement: { ...meta.statuts_paiement },
  };
}

/** GET /meta/tarifs (public) → référentiels sans tarifs. */
export async function lireReferentiels(client: ClientApi, signal?: AbortSignal): Promise<Referentiels> {
  const { data } = await client.get<unknown>('/meta/tarifs', { avecToken: false, signal });

  if (!estObjet(data) || !estObjet(data.categories) || !estObjet(data.modes_livraison) || !estObjet(data.statuts) || !estObjet(data.statuts_paiement)) {
    throw new ErreurReponseInvalide();
  }

  return extraireReferentiels(data as unknown as MetaTarifs);
}

/** Libellé d'un code ; à défaut, le code lui-même (un nouveau statut côté serveur ne doit jamais casser l'écran). */
export function libelle(table: Readonly<Record<string, string>> | null | undefined, code: string): string {
  return table?.[code] ?? code;
}
