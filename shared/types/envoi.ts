import type { CategorieProduit, ModeLivraison, StatutEnvoi, StatutPaiement } from './referentiels';
import type { PaginationMeta } from './api';

/** LigneEnvoiResource. Les prix sont CEUX DU SERVEUR : l'application les affiche, sans jamais les calculer. */
export interface LigneEnvoi {
  id: number;
  categorie_produit: CategorieProduit;
  categorie_label: string;
  quantite: number;
  poids_unitaire: number;
  poids_total: number;
  prix_unitaire: number;
  prix_total: number;
  description: string | null;
}

/** EnvoiResource, hors liste d'étapes (liste, tableau de bord, création). */
export interface Envoi {
  id: number;
  numero_suivi: string;
  expediteur_ville: string;
  expediteur_adresse: string;
  expediteur_code_postal: string;
  destinataire_nom: string;
  destinataire_telephone: string;
  destinataire_adresse: string;
  destinataire_ville: string;
  poids_kg: number;
  description_contenu: string | null;
  valeur_declaree: number | null;
  mode_livraison: ModeLivraison;
  assurance: boolean;
  prix_base: number;
  prix_assurance: number;
  prix_total: number;
  statut: StatutEnvoi;
  statut_label: string;
  statut_paiement: StatutPaiement;
  statut_paiement_label: string;
  lignes: LigneEnvoi[];
  created_at: string;
  updated_at: string;
}

export interface EtapeSuivi {
  statut: StatutEnvoi;
  label: string;
  /** Étape déjà franchie. */
  atteint: boolean;
  /** Étape en cours (une seule, ou « ANNULEE » pour un envoi annulé). */
  actuel: boolean;
}

/** GET /envois/{id} : l'envoi + sa chronologie. */
export interface EnvoiDetail extends Envoi {
  timeline: EtapeSuivi[];
}

/** GET /envois. */
export interface EnvoisListe {
  items: Envoi[];
  meta: PaginationMeta;
  stats: { total: number; en_cours: number; livres: number; annules: number };
}

/** GET /dashboard. total_depense exclut les envois annulés. */
export interface Dashboard {
  stats: { total_envois: number; en_cours: number; livres: number; total_depense: number };
  derniers_envois: Envoi[];
}
