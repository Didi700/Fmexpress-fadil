/**
 * Pont entre le client d'API et l'authentification (branchée à l'étape 3.3).
 * Le client lit ces fonctions À CHAQUE requête : l'AuthContext les enregistre au démarrage.
 */

type FournisseurToken = () => string | null | Promise<string | null>;

let fournisseurToken: FournisseurToken = () => null;
let auNonAuthentifie: () => void = () => undefined;

export const session = {
  definirFournisseurToken(fournisseur: FournisseurToken): void {
    fournisseurToken = fournisseur;
  },
  /** Appelé quand l'API répond 401 à une requête authentifiée (token expiré ou révoqué). */
  definirSurNonAuthentifie(rappel: () => void): void {
    auNonAuthentifie = rappel;
  },
  obtenirToken(): string | null | Promise<string | null> {
    return fournisseurToken();
  },
  surNonAuthentifie(): void {
    auNonAuthentifie();
  },
  /** Pour les tests. */
  reinitialiser(): void {
    fournisseurToken = () => null;
    auNonAuthentifie = () => undefined;
  },
};
