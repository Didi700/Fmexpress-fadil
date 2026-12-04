/**
 * Couleurs des badges de statut (codes de l'API). Un code inconnu (nouveau statut côté serveur) reçoit un style
 * neutre. Tous les couples texte/fond passent le contraste WCAG AA (4,5:1) : voir __tests__/theme.
 */

export interface StyleStatut {
  fond: string;
  texte: string;
}

const ATTENTE: StyleStatut = { fond: '#FFF1BF', texte: '#5A4300' };
const EN_COURS: StyleStatut = { fond: '#DCEAF8', texte: '#003A75' };
const ARRIVE: StyleStatut = { fond: '#DDF1E6', texte: '#0B5C34' };
const LIVRE: StyleStatut = { fond: '#0B6B3A', texte: '#FFFFFF' };
const ANNULE: StyleStatut = { fond: '#FDECEA', texte: '#8A1C14' };
const NEUTRE: StyleStatut = { fond: '#E9EDF3', texte: '#334155' };

export const STYLES_STATUT: Readonly<Record<string, StyleStatut>> = {
  EN_ATTENTE_CONFIRMATION: ATTENTE,
  CONFIRMEE: EN_COURS,
  RECUPERE: EN_COURS,
  EN_PREPARATION: EN_COURS,
  EN_TRANSIT: EN_COURS,
  ARRIVE_BENIN: ARRIVE,
  EN_LIVRAISON: ARRIVE,
  LIVRE,
  ANNULEE: ANNULE,
};

export const styleStatut = (code: string): StyleStatut => STYLES_STATUT[code] ?? NEUTRE;
export const STYLE_NEUTRE = NEUTRE;
