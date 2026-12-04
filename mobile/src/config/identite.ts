/**
 * Textes de la marque, utilisés tant que /meta/tarifs n'a pas répondu (l'écran de connexion s'affiche avant).
 * Ce ne sont ni des tarifs ni des secrets. Synchronisés avec l'API par __tests__/shared/contract.test.ts.
 */
export const IDENTITE_PAR_DEFAUT = {
  nom: 'FM EXPRESS',
  slogan: 'The Bridge of Nations',
  sous_titre: 'FRANCE ⟷ BÉNIN',
} as const;

export interface Identite {
  nom: string;
  slogan: string;
  sous_titre: string;
}
