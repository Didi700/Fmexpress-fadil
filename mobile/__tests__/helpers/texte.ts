import { screen } from '@testing-library/react-native';

type Noeud = { children?: Array<Noeud | string> | null } | string | null;

/** Tout le texte affiché à l'écran (espaces insécables normalisés), sans dépendre de la structure ni de JSON.stringify. */
export function texteVisible(noeud: Noeud = screen.toJSON() as unknown as Noeud): string {
  if (noeud === null) return '';
  if (typeof noeud === 'string') return noeud.replace(/[  ]/g, ' ');

  const enfants = (noeud as { children?: Array<Noeud> | null }).children;

  if (Array.isArray(enfants)) return enfants.map((e) => texteVisible(e)).join(' ');

  return '';
}
