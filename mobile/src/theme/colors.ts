/**
 * Identité visuelle FM EXPRESS : drapeaux de la France et du Bénin, dégradé bleu → vert.
 * Les couleurs de TEXTE passent le contraste WCAG AA (4,5:1) : voir __tests__/theme/colors.test.ts.
 */

export const drapeaux = {
  france: { bleu: '#0055A4', blanc: '#FFFFFF', rouge: '#EF4135' },
  benin: { vert: '#008751', jaune: '#FCD116', rouge: '#E8112D' },
} as const;

export const couleurs = {
  primaire: drapeaux.france.bleu,
  secondaire: drapeaux.benin.vert,
  /** Accent décoratif uniquement (jamais un texte blanc posé dessus : contraste insuffisant). */
  accent: drapeaux.benin.jaune,
  /** Dégradé de la marque (en-têtes). */
  degrade: [drapeaux.france.bleu, drapeaux.benin.vert] as const,
  surDegrade: '#FFFFFF',

  fond: '#F4F7FB',
  surface: '#FFFFFF',
  bordure: '#D5DCE8',
  texte: '#14213D',
  texteSecondaire: '#475569',

  erreur: '#B3261E',
  erreurFond: '#FDECEA',
  succes: '#0B6B3A',
  succesFond: '#E6F4EC',
} as const;
