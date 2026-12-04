import type { CategorieProduit, ModeLivraison, StatutEnvoi, StatutPaiement } from './referentiels';

/**
 * GET /meta/tarifs. L'API renvoie aussi `prix`, `multiplicateur` et `assurance_taux` : ils ne servent QU'À
 * L'AFFICHAGE d'un éventuel écran « Tarifs ». INTERDIT de s'en servir pour calculer un prix
 * (test d'architecture : __tests__/architecture). Le prix d'un envoi vient de POST /envois/simulation.
 */
export interface MetaTarifs {
  identite: { nom: string; slogan: string; sous_titre: string };
  assurance_taux: number;
  modes_livraison: Record<ModeLivraison, { label: string; delai: string; multiplicateur: number }>;
  categories: Record<CategorieProduit, { label: string; prix: number; forfait: boolean }>;
  statuts: Record<StatutEnvoi, string>;
  statuts_paiement: Record<StatutPaiement, string>;
}
