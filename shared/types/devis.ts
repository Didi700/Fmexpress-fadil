import type { CategorieProduit, ModeLivraison } from './referentiels';

/** Un article saisi par le client. `poids` = poids TOTAL de la ligne en kg (même pour un forfait). */
export interface ArticleSaisi {
  categorie: CategorieProduit;
  quantite: number;
  poids: number;
  description?: string;
}

/**
 * Corps de POST /envois/simulation. AUCUN prix : le serveur est la seule référence.
 * `valeur_declaree` est obligatoire (et > 0) si `assurance` vaut true.
 */
export interface DevisSaisi {
  mode_livraison: ModeLivraison;
  assurance?: boolean;
  valeur_declaree?: number;
  articles: ArticleSaisi[];
}

/** Corps de POST /envois : le devis + les adresses. */
export interface EnvoiSaisi extends DevisSaisi {
  expediteur_ville: string;
  expediteur_adresse: string;
  expediteur_code_postal: string;
  destinataire_nom: string;
  destinataire_telephone: string;
  destinataire_adresse: string;
  destinataire_ville: string;
  description_contenu?: string;
}

/** Ligne d'un devis (pas d'identifiant : rien n'est enregistré). */
export interface LigneDevis {
  categorie_produit: CategorieProduit;
  quantite: number;
  poids_unitaire: number;
  poids_total: number;
  prix_unitaire: number;
  prix_total: number;
  description: string | null;
}

/** Réponse de POST /envois/simulation : seul prix à afficher avant la création. */
export interface Devis {
  lignes: LigneDevis[];
  poids_kg: number;
  prix_base: number;
  prix_assurance: number;
  prix_total: number;
  delai: string;
}
