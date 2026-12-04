import fs from 'node:fs';
import path from 'node:path';

import type { MetaTarifs } from '@shared/meta';

import { ErreurReponseInvalide, ErreurReseau, creerClientApi } from '@/api';
import { extraireReferentiels, libelle, lireReferentiels } from '@/api/meta';

import { fauxFetch, succes } from '../helpers/fauxFetch';

const contrat = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../../shared/contract/meta-tarifs.json'), 'utf8'));
const meta: MetaTarifs = contrat.data;

describe('extraireReferentiels : libellés sans aucun tarif', () => {
  const ref = extraireReferentiels(meta);

  it('ne conserve AUCUN tarif ni coefficient (prix, multiplicateur, assurance_taux)', () => {
    const json = JSON.stringify(ref);

    expect(json).not.toMatch(/prix|multiplicateur|assurance_taux/);
    // Et aucune valeur numérique de tarif n'a été recopiée sous un autre nom.
    for (const categorie of ref.categories) expect(Object.keys(categorie).sort()).toEqual(['code', 'forfait', 'label']);
    for (const mode of ref.modes) expect(Object.keys(mode).sort()).toEqual(['code', 'delai', 'label']);
  });

  it("reprend les libellés, délais et indicateurs de forfait de l'API", () => {
    expect(ref.categories).toHaveLength(9);
    expect(ref.categories.find((c) => c.code === 'TELEPHONE')).toEqual({ code: 'TELEPHONE', label: 'Téléphone portable', forfait: true });
    expect(ref.categories.find((c) => c.code === 'STANDARD')).toMatchObject({ label: 'Produit standard', forfait: false });
    expect(ref.modes).toEqual([
      { code: 'EXPRESS', label: 'Express', delai: '7-10 jours ouvrés' },
      { code: 'URGENTE', label: 'Urgente', delai: '3-5 jours ouvrés' },
    ]);
    expect(ref.statuts.ARRIVE_BENIN).toBe('Arrivé au Bénin');
    expect(ref.statutsPaiement.PAYE).toBe('Payé');
  });

  it("identité : slogan et sous-titre de l'API, nom d'affichage « FM EXPRESS »", () => {
    expect(ref.identite).toEqual({ nom: 'FM EXPRESS', slogan: 'The Bridge of Nations', sous_titre: 'FRANCE ⟷ BÉNIN' });
  });

  it("n'est pas une référence vers l'objet de l'API (aucune mutation possible)", () => {
    expect(ref.statuts).not.toBe(meta.statuts);
    expect(ref.statuts).toEqual(meta.statuts);
  });
});

describe('libelle', () => {
  it('renvoie le libellé, ou le code lui-même pour une valeur inconnue (jamais de plantage)', () => {
    const ref = extraireReferentiels(meta);

    expect(libelle(ref.statuts, 'LIVRE')).toBe('Livré');
    expect(libelle(ref.statuts, 'NOUVEAU_STATUT')).toBe('NOUVEAU_STATUT');
    expect(libelle(null, 'LIVRE')).toBe('LIVRE');
    expect(libelle(undefined, 'LIVRE')).toBe('LIVRE');
  });
});

describe('lireReferentiels', () => {
  it('appelle GET /meta/tarifs en route publique (sans token) et renvoie des référentiels', async () => {
    const f = fauxFetch(succes(meta, 'Tarifs et référentiels.'));
    const client = creerClientApi({ baseUrl: 'http://api.test/api/v1', fetchImpl: f as unknown as typeof fetch, obtenirToken: () => 'JETON' });
    const ref = await lireReferentiels(client);

    expect(f.mock.calls[0]?.[0]).toBe('http://api.test/api/v1/meta/tarifs');
    expect(f.mock.calls[0]?.[1].headers).not.toHaveProperty('Authorization');
    expect(ref.categories).toHaveLength(9);
  });

  it.each([
    ['sans catégories', { ...meta, categories: undefined }],
    ['statuts en liste', { ...meta, statuts: ['LIVRE'] }],
    ['données nulles', null],
    ['données en texte', 'tarifs'],
  ])('réponse mal formée (%s) → ErreurReponseInvalide', async (_cas, data) => {
    const f = fauxFetch(succes(data));
    const client = creerClientApi({ baseUrl: 'http://api.test/api/v1', fetchImpl: f as unknown as typeof fetch });

    await expect(lireReferentiels(client)).rejects.toBeInstanceOf(ErreurReponseInvalide);
  });

  it('propage les erreurs du client (réseau)', async () => {
    const f = fauxFetch(new TypeError('Network request failed'));
    const client = creerClientApi({ baseUrl: 'http://api.test/api/v1', fetchImpl: f as unknown as typeof fetch });

    await expect(lireReferentiels(client)).rejects.toBeInstanceOf(ErreurReseau);
  });
});
