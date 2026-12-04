import fs from 'node:fs';
import path from 'node:path';

import { IDENTITE_PAR_DEFAUT } from '@/config/identite';

import { contrats } from '../../../shared/types/contract-check';

const dossier = path.resolve(__dirname, '../../../shared/contract');
const lire = (nom: string) => JSON.parse(fs.readFileSync(path.join(dossier, `${nom}.json`), 'utf8'));
const fichiers = fs.readdirSync(dossier).filter((f) => f.endsWith('.json')).map((f) => f.replace(/\.json$/, '')).sort();

describe('contrat API ⟷ types partagés', () => {
  it("chaque exemple de shared/contract est vérifié par contract-check.ts (et inversement)", () => {
    expect(Object.keys(contrats).sort()).toEqual(fichiers);
  });

  it.each(fichiers)("%s : enveloppe { success, message, data, errors } cohérente", (nom) => {
    const json = lire(nom);

    expect(Object.keys(json).sort()).toEqual(['data', 'errors', 'message', 'success']);
    expect(typeof json.message).toBe('string');

    if (json.success) {
      expect(json.errors).toBeNull();
      expect(json.data).not.toBeNull();
    } else {
      expect(json.data).toBeNull();
    }
  });

  it("aucun exemple ne contient un vrai token ni un mot de passe", () => {
    for (const nom of fichiers) {
      const brut = fs.readFileSync(path.join(dossier, `${nom}.json`), 'utf8');

      expect(brut).not.toMatch(/\|[A-Za-z0-9]{40}/);
      expect(brut.toLowerCase()).not.toContain('password');
    }
  });

  it('le slogan et le sous-titre de repli sont identiques à ceux de /meta/tarifs', () => {
    const { identite } = lire('meta-tarifs').data;

    expect(identite.slogan).toBe(IDENTITE_PAR_DEFAUT.slogan);
    expect(identite.sous_titre).toBe(IDENTITE_PAR_DEFAUT.sous_titre);
  });
});

describe('erreurs 422 : les clés contiennent des POINTS et sont des clés littérales, jamais un chemin', () => {
  const erreurs: Record<string, string[]> = lire('erreur-validation').errors;

  it("« articles.0.poids » est UNE clé de l'objet", () => {
    expect(Object.keys(erreurs)).toContain('articles.0.poids');
    expect(erreurs['articles.0.poids']).toEqual([expect.stringContaining('poids de l\'article 1')]);
  });

  it("aucune clé parente n'existe : lire « articles » puis « 0 » puis « poids » ne donne rien", () => {
    expect('articles' in erreurs).toBe(false);
    expect(erreurs['articles']).toBeUndefined();
    expect((erreurs as unknown as { articles?: unknown[] }).articles?.[0]).toBeUndefined();
  });

  it('un découpage par points (comportement INTERDIT) perdrait le message', () => {
    // Démonstration : si un client traitait la clé comme un chemin, il ne retrouverait rien.
    const parChemin = (cle: string) => cle.split('.').reduce<unknown>((acc, partie) => (acc as Record<string, unknown> | undefined)?.[partie], erreurs);

    expect(parChemin('articles.0.poids')).toBeUndefined();
    expect(erreurs['articles.0.poids']).toBeDefined();
  });

  it('chaque message est du français lisible, sans clé brute', () => {
    for (const messages of Object.values(erreurs)) {
      for (const message of messages) {
        expect(message).not.toContain('validation.');
        expect(message.length).toBeGreaterThan(8);
      }
    }
  });
});
