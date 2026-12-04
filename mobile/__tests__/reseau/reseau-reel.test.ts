import http from 'node:http';
import type { AddressInfo } from 'node:net';

import { creerClientApi } from '@/api/client';
import { ErreurDelai, ErreurLimite, ErreurReseau, ErreurValidation } from '@/api/errors';

/**
 * Test d'intégration : le client contre un VRAI serveur HTTP local (port éphémère, aucune API du projet),
 * avec le vrai `fetch` de Node (l'environnement jest-expo n'en fournit qu'une doublure), de vrais en-têtes
 * et de vrais délais. Lancé par `jest.reseau.config.js` (environnement Node pur, SANS le preset jest-expo qui remplace fetch).
 */
let serveur: http.Server;
let base: string;
let dernierEntetes: http.IncomingHttpHeaders = {};
let dernierCorps = '';
const minuteurs = new Set<ReturnType<typeof setTimeout>>();

beforeAll(async () => {
  serveur = http.createServer((req, res) => {
    dernierEntetes = req.headers;
    let corps = '';
    req.on('data', (c) => (corps += c));
    req.on('end', () => {
      dernierCorps = corps;
      const json = (status: number, objet: unknown, entetes: Record<string, string> = {}) => {
        res.writeHead(status, { 'Content-Type': 'application/json', ...entetes });
        res.end(JSON.stringify(objet));
      };

      switch (req.url) {
        case '/ok':
          return json(200, { success: true, message: 'Bien reçu.', data: { recu: corps }, errors: null });
        case '/limite':
          return json(429, { success: false, message: 'Trop de requêtes, réessayez dans un instant.', data: null, errors: null }, { 'Retry-After': '37' });
        case '/validation':
          return json(422, { success: false, message: 'Les données envoyées sont invalides.', data: null, errors: { 'articles.0.poids': ['Le champ poids de l\'article 1 est obligatoire.'] } });
        case '/lent':
          return void minuteurs.add(setTimeout(() => json(200, { success: true, message: 'tard', data: {}, errors: null }), 2000));
        default:
          return json(404, { success: false, message: 'Ressource introuvable.', data: null, errors: null });
      }
    });
  });

  await new Promise<void>((resolve) => serveur.listen(0, '127.0.0.1', resolve));
  base = `http://127.0.0.1:${(serveur.address() as AddressInfo).port}`;
});

afterAll(async () => {
  minuteurs.forEach(clearTimeout);
  serveur.closeAllConnections();
  await new Promise<void>((resolve) => serveur.close(() => resolve()));
});

describe('client d\'API contre un vrai serveur HTTP', () => {
  it('succès : en-têtes réellement envoyés (Accept, Bearer, Content-Type) et corps JSON', async () => {
    const client = creerClientApi({ baseUrl: base, obtenirToken: () => 'JETON-REEL' });
    const r = await client.post<{ recu: string }>('/ok', { a: 1 });

    expect(r.message).toBe('Bien reçu.');
    expect(JSON.parse(r.data.recu)).toEqual({ a: 1 });
    expect(dernierEntetes.accept).toBe('application/json');
    expect(dernierEntetes.authorization).toBe('Bearer JETON-REEL');
    expect(dernierEntetes['content-type']).toBe('application/json');
    expect(JSON.parse(dernierCorps)).toEqual({ a: 1 });
  });

  it("route publique : aucun en-tête Authorization n'est envoyé", async () => {
    await creerClientApi({ baseUrl: base, obtenirToken: () => 'JETON-REEL' }).get('/ok', { avecToken: false });

    expect(dernierEntetes.authorization).toBeUndefined();
  });

  it('429 : le vrai en-tête Retry-After est lu', async () => {
    const e = await creerClientApi({ baseUrl: base }).get('/limite', { avecToken: false }).catch((x: unknown) => x);

    expect(e).toBeInstanceOf(ErreurLimite);
    expect((e as ErreurLimite).attenteSecondes).toBe(37);
  });

  it('422 : la clé littérale « articles.0.poids » traverse le vrai réseau intacte', async () => {
    const e = (await creerClientApi({ baseUrl: base }).post('/validation', {}, { avecToken: false }).catch((x: unknown) => x)) as ErreurValidation;

    expect(e).toBeInstanceOf(ErreurValidation);
    expect(Object.keys(e.champs)).toEqual(['articles.0.poids']);
    expect(e.premierMessage('articles.0.poids')).toContain("poids de l'article 1");
  });

  it('délai : une réponse plus lente que le délai → ErreurDelai (vrai minuteur, vraie annulation)', async () => {
    const debut = Date.now();
    const e = await creerClientApi({ baseUrl: base }).get('/lent', { avecToken: false, delaiMs: 300 }).catch((x: unknown) => x);

    expect(e).toBeInstanceOf(ErreurDelai);
    expect(Date.now() - debut).toBeLessThan(1500);
  });

  it('annulation par l\'appelant sur une vraie requête en cours → erreur « annulee », pas un délai', async () => {
    const controleur = new AbortController();
    const promesse = creerClientApi({ baseUrl: base }).get('/lent', { avecToken: false, signal: controleur.signal }).catch((x: unknown) => x);

    setTimeout(() => controleur.abort(), 100);

    expect(((await promesse) as { genre: string }).genre).toBe('annulee');
  });

  it('serveur injoignable (connexion refusée) → ErreurReseau', async () => {
    // Port 1 : refusé immédiatement sur 127.0.0.1.
    const e = await creerClientApi({ baseUrl: 'http://127.0.0.1:1' }).get('/ok', { avecToken: false }).catch((x: unknown) => x);

    expect(e).toBeInstanceOf(ErreurReseau);
    expect(String((e as Error).message)).not.toContain('127.0.0.1');
  });
});
