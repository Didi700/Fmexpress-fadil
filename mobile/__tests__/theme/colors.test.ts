import { couleurs, drapeaux } from '@/theme';

import { contraste } from '../helpers/contraste';

describe('identité visuelle', () => {
  it('reprend les couleurs des drapeaux de la France et du Bénin', () => {
    expect(drapeaux.france).toEqual({ bleu: '#0055A4', blanc: '#FFFFFF', rouge: '#EF4135' });
    expect(drapeaux.benin).toEqual({ vert: '#008751', jaune: '#FCD116', rouge: '#E8112D' });
  });

  it('le dégradé de la marque va du bleu de la France au vert du Bénin', () => {
    expect(couleurs.degrade).toEqual([drapeaux.france.bleu, drapeaux.benin.vert]);
  });

  it('toutes les couleurs sont des hexadécimaux #RRGGBB valides', () => {
    for (const valeur of Object.values(couleurs).flat()) {
      expect(valeur).toMatch(/^#[0-9A-F]{6}$/i);
    }
  });

  it('le texte blanc est lisible sur les deux extrémités du dégradé (WCAG AA, 4,5:1)', () => {
    for (const fond of couleurs.degrade) {
      expect(contraste(couleurs.surDegrade, fond)).toBeGreaterThanOrEqual(4.5);
    }
  });

  it.each([
    ['texte sur fond', couleurs.texte, couleurs.fond],
    ['texte sur surface', couleurs.texte, couleurs.surface],
    ['texte secondaire sur surface', couleurs.texteSecondaire, couleurs.surface],
    ['texte secondaire sur fond', couleurs.texteSecondaire, couleurs.fond],
    ['erreur sur fond d\'erreur', couleurs.erreur, couleurs.erreurFond],
    ['erreur sur surface', couleurs.erreur, couleurs.surface],
    ['succès sur surface', couleurs.succes, couleurs.surface],
    ['succès sur fond de succès', couleurs.succes, couleurs.succesFond],
  ])('contraste suffisant : %s', (_nom, texte, fond) => {
    expect(contraste(texte, fond)).toBeGreaterThanOrEqual(4.5);
  });

  it("le jaune du Bénin n'est qu'un accent : il ne convient PAS comme fond d'un texte blanc", () => {
    expect(contraste(couleurs.surDegrade, couleurs.accent)).toBeLessThan(4.5);
  });
});
