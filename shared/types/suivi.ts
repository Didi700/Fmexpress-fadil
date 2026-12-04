import type { CategorieProduit, ModeLivraison, StatutEnvoi } from './referentiels';
import type { EtapeSuivi } from './envoi';

/**
 * GET /suivi/{numero} (public, sans compte). Volontairement SANS e-mail, téléphone, adresse complète
 * ni identité d'administrateur ; le nom du destinataire est abrégé (« Koffi M. »).
 */
export interface SuiviPublic {
  numero_suivi: string;
  statut: StatutEnvoi;
  statut_label: string;
  mode_livraison: ModeLivraison;
  poids_kg: number;
  created_at: string;
  updated_at: string;
  expediteur: { ville: string };
  destinataire: { nom: string; ville: string };
  articles: Array<{
    categorie: CategorieProduit;
    categorie_label: string;
    quantite: number;
    poids_total: number;
  }>;
  timeline: EtapeSuivi[];
}
