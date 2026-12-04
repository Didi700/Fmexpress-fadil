import type { InscriptionSaisie, LoginSaisi } from '@shared/requetes';

/**
 * Validation des formulaires d'authentification, pour l'AGRÉMENT seulement : le serveur reste l'autorité et
 * ses erreurs (422) s'affichent aussi sous les champs. Mêmes règles et mêmes messages que les FormRequests.
 * Les clés sont les noms de champs du SERVEUR (email, password, password_confirmation, prenom, nom, telephone).
 */

export type ErreursFormulaire = Partial<Record<string, string>>;

const MOTIF_EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export const normaliserEmail = (email: string): string => email.trim().toLowerCase();

function verifierEmail(brut: string, erreurs: ErreursFormulaire): void {
  const email = normaliserEmail(brut);

  if (email === '') erreurs.email = "L'adresse e-mail est obligatoire.";
  else if (email.length > 255) erreurs.email = "L'adresse e-mail ne doit pas dépasser 255 caractères.";
  else if (!MOTIF_EMAIL.test(email)) erreurs.email = "L'adresse e-mail n'est pas valide.";
}

export function validerConnexion(saisie: { email: string; password: string }): ErreursFormulaire {
  const erreurs: ErreursFormulaire = {};

  verifierEmail(saisie.email, erreurs);

  if (saisie.password === '') erreurs.password = 'Le mot de passe est obligatoire.';
  else if (saisie.password.length > 255) erreurs.password = 'Le mot de passe ne doit pas dépasser 255 caractères.';

  return erreurs;
}

export interface SaisieInscription {
  prenom: string;
  nom: string;
  email: string;
  telephone: string;
  password: string;
  confirmation: string;
}

export function validerInscription(saisie: SaisieInscription): ErreursFormulaire {
  const erreurs: ErreursFormulaire = {};

  for (const [cle, libelle] of [['prenom', 'prénom'], ['nom', 'nom']] as const) {
    const valeur = saisie[cle].trim();

    if (valeur === '') erreurs[cle] = cle === 'prenom' ? 'Le prénom est obligatoire.' : 'Le nom est obligatoire.';
    else if (valeur.length > 255) erreurs[cle] = `Le ${libelle} ne doit pas dépasser 255 caractères.`;
  }

  verifierEmail(saisie.email, erreurs);

  if (saisie.telephone.trim().length > 20) erreurs.telephone = 'Le téléphone ne doit pas dépasser 20 caractères.';

  if (saisie.password === '') erreurs.password = 'Le mot de passe est obligatoire.';
  else if (saisie.password.length < 8) erreurs.password = 'Le mot de passe doit contenir au moins 8 caractères.';
  else if (saisie.password.length > 255) erreurs.password = 'Le mot de passe ne doit pas dépasser 255 caractères.';

  if (!erreurs.password && saisie.confirmation !== saisie.password) {
    erreurs.password_confirmation = 'La confirmation du mot de passe ne correspond pas.';
  }

  return erreurs;
}

export const sansErreur = (erreurs: ErreursFormulaire): boolean => Object.keys(erreurs).length === 0;

export function construireConnexion(saisie: { email: string; password: string }, deviceName: string): LoginSaisi {
  return { email: normaliserEmail(saisie.email), password: saisie.password, device_name: deviceName };
}

export function construireInscription(saisie: SaisieInscription, deviceName: string): InscriptionSaisie {
  const telephone = saisie.telephone.trim();

  return {
    prenom: saisie.prenom.trim(),
    nom: saisie.nom.trim(),
    email: normaliserEmail(saisie.email),
    password: saisie.password,
    password_confirmation: saisie.confirmation,
    ...(telephone !== '' ? { telephone } : {}),
    device_name: deviceName,
  };
}
