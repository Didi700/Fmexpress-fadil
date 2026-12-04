import { STYLE_NEUTRE, STYLES_STATUT, styleStatut } from '@/theme';

import { contraste } from '../helpers/contraste';

const CODES_API = ['EN_ATTENTE_CONFIRMATION', 'CONFIRMEE', 'RECUPERE', 'EN_PREPARATION', 'EN_TRANSIT', 'ARRIVE_BENIN', 'EN_LIVRAISON', 'LIVRE', 'ANNULEE'];

describe('couleurs des statuts', () => {
  it("couvre les 9 statuts de l'API", () => {
    for (const code of CODES_API) expect(STYLES_STATUT).toHaveProperty(code);
  });

  it.each([...CODES_API, 'STATUT_INCONNU'])('%s : texte lisible sur son fond (WCAG AA, 4,5:1)', (code) => {
    const { fond, texte } = styleStatut(code);

    expect(contraste(texte, fond)).toBeGreaterThanOrEqual(4.5);
  });

  it('un statut inconnu reçoit le style neutre (jamais de plantage)', () => {
    expect(styleStatut('NOUVEAU_STATUT')).toBe(STYLE_NEUTRE);
  });

  it("l'annulation et la livraison se distinguent des autres (rouge / vert plein)", () => {
    expect(styleStatut('ANNULEE')).not.toEqual(styleStatut('LIVRE'));
    expect(styleStatut('LIVRE').fond).not.toBe(styleStatut('EN_TRANSIT').fond);
  });
});
