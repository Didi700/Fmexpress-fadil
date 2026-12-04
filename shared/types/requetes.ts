import type { StatutEnvoi, ModeLivraison } from './referentiels';

export interface LoginSaisi {
  email: string;
  password: string;
  /** « ios- » + identifiant aléatoire court, sans donnée personnelle. */
  device_name?: string;
}

export interface InscriptionSaisie {
  prenom: string;
  nom: string;
  email: string;
  password: string;
  password_confirmation: string;
  telephone?: string;
  device_name?: string;
}

export interface ProfilSaisi {
  prenom: string;
  nom: string;
  email: string;
  telephone?: string | null;
}

export interface MotDePasseSaisi {
  current_password: string;
  password: string;
  password_confirmation: string;
}

/** Paramètres de GET /envois (tous optionnels). Dates au format AAAA-MM-JJ. */
export interface EnvoisFiltres {
  search?: string;
  statut?: StatutEnvoi;
  mode_livraison?: ModeLivraison;
  date_debut?: string;
  date_fin?: string;
  page?: number;
}
