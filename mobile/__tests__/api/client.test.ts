import fs from 'node:fs';
import path from 'node:path';

import {
  creerClientApi,
  construireUrl,
  lireRetryAfter,
  ErreurAcces,
  ErreurAnnulee,
  ErreurApi,
  ErreurAuthentification,
  ErreurCompteNonClient,
  ErreurStockage,
  ErreurDelai,
  ErreurHttp,
  ErreurInconnue,
  ErreurIntrouvable,
  ErreurLimite,
  ErreurReponseInvalide,
  ErreurReseau,
  ErreurServeur,
  ErreurValidation,
  MESSAGES,
  enErreurApi,
  messageUtilisateur,
} from '@/api';

import { echec, fauxFetch, fetchSansReponse, reponse, succes } from '../helpers/fauxFetch';

const BASE = 'http://api.test/api/v1';
const fixture = (nom: string) => JSON.parse(fs.readFileSync(path.resolve(__dirname, `../../../shared/contract/${nom}.json`), 'utf8'));

function client(fetchImpl: ReturnType<typeof fauxFetch>, extra: Partial<Parameters<typeof creerClientApi>[0]> = {}) {
  return creerClientApi({ baseUrl: BASE, fetchImpl: fetchImpl as unknown as typeof fetch, obtenirToken: () => 'JETON-DE-TEST', ...extra });
}

async function erreurDe(promesse: Promise<unknown>): Promise<ErreurApi> {
  try {
    await promesse;
  } catch (e) {
    return enErreurApi(e);
  }

  throw new Error("La requête aurait dû échouer");
}

describe('succès et enveloppe', () => {
  it('déballe { success, message, data } et renvoie data + message', async () => {
    const f = fauxFetch(succes({ valeur: 42 }, 'Message du serveur'));

    await expect(client(f).get('/chose')).resolves.toEqual({ data: { valeur: 42 }, message: 'Message du serveur' });
  });

  it('accepte data: null (ex. déconnexion)', async () => {
    const f = fauxFetch(succes(null, 'Déconnexion réussie.'));

    await expect(client(f).post('/auth/logout')).resolves.toEqual({ data: null, message: 'Déconnexion réussie.' });
  });

  it('lit les vraies réponses du contrat (connexion, tarifs)', async () => {
    const login = fixture('auth-login');
    const r = await client(fauxFetch(reponse({ status: 200, corps: login }))).post<typeof login.data>('/auth/login', {}, { avecToken: false });

    expect(r.data.user.role).toBe('CLIENT');
    expect(r.data.token_type).toBe('Bearer');
  });
});

describe('construction de la requête', () => {
  it("envoie Accept JSON, la méthode et l'URL complète ; pas de corps ni de Content-Type sur un GET", async () => {
    const f = fauxFetch(succes({}));
    await client(f).get('/meta/tarifs', { avecToken: false });

    const [url, init] = f.mock.calls[0] as [string, RequestInit];

    expect(url).toBe(`${BASE}/meta/tarifs`);
    expect(init.method).toBe('GET');
    expect(init.headers).toEqual({ Accept: 'application/json' });
    expect(init.body).toBeUndefined();
  });

  it('ajoute le token Bearer aux requêtes authentifiées (fournisseur synchrone ou asynchrone)', async () => {
    const f = fauxFetch(succes({}));

    await client(f).get('/envois');
    await client(f, { obtenirToken: async () => 'AUTRE-JETON' }).get('/envois');

    expect((f.mock.calls[0]?.[1].headers as Record<string, string>).Authorization).toBe('Bearer JETON-DE-TEST');
    expect((f.mock.calls[1]?.[1].headers as Record<string, string>).Authorization).toBe('Bearer AUTRE-JETON');
  });

  it("n'envoie JAMAIS le token sur une route publique (avecToken: false)", async () => {
    const f = fauxFetch(succes({}));
    await client(f).get('/suivi/FM2026110001', { avecToken: false });

    expect(f.mock.calls[0]?.[1].headers).not.toHaveProperty('Authorization');
  });

  it('envoie un corps JSON avec Content-Type, et pas de Content-Type sans corps', async () => {
    const f = fauxFetch(succes({}));

    await client(f).post('/envois/simulation', { mode_livraison: 'EXPRESS', articles: [] });
    await client(f).post('/auth/logout');

    const [, avec] = f.mock.calls[0] as [string, RequestInit];
    const [, sans] = f.mock.calls[1] as [string, RequestInit];

    expect(avec.method).toBe('POST');
    expect(JSON.parse(avec.body as string)).toEqual({ mode_livraison: 'EXPRESS', articles: [] });
    expect((avec.headers as Record<string, string>)['Content-Type']).toBe('application/json');
    expect(sans.body).toBeUndefined();
    expect(sans.headers).not.toHaveProperty('Content-Type');
  });

  it('sérialise les paramètres d\'URL (encodés, valeurs vides ignorées) et gère la barre finale de la base', () => {
    expect(construireUrl(`${BASE}/`, '/envois', { search: 'été & co', page: 2, vide: '', rien: null, absent: undefined, actif: true })).toBe(
      `${BASE}/envois?search=%C3%A9t%C3%A9%20%26%20co&page=2&actif=true`,
    );
    expect(construireUrl(BASE, '/envois', {})).toBe(`${BASE}/envois`);
  });

  it('refuse un chemin sans « / » initial (erreur de programmation)', async () => {
    await expect(client(fauxFetch(succes({}))).get('envois')).rejects.toThrow('doit commencer par');
  });
});

describe('422 : erreurs par champ, clés à points lues telles quelles', () => {
  const corps422 = fixture('erreur-validation');

  it("conserve les clés littérales du contrat réel (« articles.0.poids »)", async () => {
    const e = await erreurDe(client(fauxFetch(reponse({ status: 422, corps: corps422 }))).post('/envois/simulation', {}));

    expect(e).toBeInstanceOf(ErreurValidation);

    const v = e as ErreurValidation;

    expect(v.genre).toBe('validation');
    expect(v.statut).toBe(422);
    expect(Object.keys(v.champs).sort()).toEqual(Object.keys(corps422.errors).sort());
    expect(Object.keys(v.champs)).toContain('articles.0.poids');
    expect(v.champs['articles.0.poids']).toEqual(corps422.errors['articles.0.poids']);
    expect(v.premierMessage('articles.0.poids')).toContain("poids de l'article 1");
    expect(v.message).toBe('Les données envoyées sont invalides.');
  });

  it("ne reconstruit JAMAIS de structure imbriquée : « articles » n'existe pas", async () => {
    const v = (await erreurDe(client(fauxFetch(reponse({ status: 422, corps: corps422 }))).post('/x', {}))) as ErreurValidation;

    expect('articles' in v.champs).toBe(false);
    expect(v.champs.articles).toBeUndefined();
    expect(v.premierMessage('articles')).toBeUndefined();
    expect(v.premierMessage('poids')).toBeUndefined();
  });

  it('ignore les valeurs qui ne sont pas des listes de textes, sans casser', async () => {
    const corps = { success: false, message: 'Invalide.', data: null, errors: { a: ['ok'], b: 'pas une liste', c: [1, 2], d: [], e: ['x', 3, 'y'] } };
    const v = (await erreurDe(client(fauxFetch(reponse({ status: 422, corps }))).post('/x', {}))) as ErreurValidation;

    expect(v.champs).toEqual({ a: ['ok'], e: ['x', 'y'] });
  });

  it("une clé « __proto__ » venue du serveur reste une simple clé : aucune pollution de prototype", async () => {
    const brut = '{"success":false,"message":"Invalide.","data":null,"errors":{"__proto__":["piège"],"constructor":["autre"]}}';
    const v = (await erreurDe(client(fauxFetch(reponse({ status: 422, corps: brut }))).post('/x', {}))) as ErreurValidation;

    expect(Object.getPrototypeOf(v.champs)).toBe(Object.prototype);
    expect(({} as Record<string, unknown>).piège).toBeUndefined();
    expect(Object.keys(v.champs).sort()).toEqual(['__proto__', 'constructor']);
    expect(v.premierMessage('constructor')).toBe('autre');
  });

  it("errors absent ou invalide → aucun champ, mais bien une ErreurValidation", async () => {
    for (const errors of [null, undefined, 'texte', ['liste']]) {
      const v = (await erreurDe(client(fauxFetch(reponse({ status: 422, corps: { success: false, message: 'Invalide.', data: null, errors } }))).post('/x', {}))) as ErreurValidation;

      expect(v).toBeInstanceOf(ErreurValidation);
      expect(v.champs).toEqual({});
    }
  });
});

describe('429 : Retry-After', () => {
  const avec = (entetes: Record<string, string>, message = 'Trop de requêtes, réessayez dans un instant.', extra = {}) =>
    erreurDe(client(fauxFetch(echec(429, message, null, entetes)), extra).get('/suivi/FM2026110001', { avecToken: false })) as Promise<ErreurLimite>;

  it('lit Retry-After en secondes et garde le message français du serveur', async () => {
    const e = await avec({ 'Retry-After': '42' }, 'Trop de tentatives de connexion. Réessayez dans 42 secondes.');

    expect(e).toBeInstanceOf(ErreurLimite);
    expect(e.genre).toBe('limite');
    expect(e.statut).toBe(429);
    expect(e.attenteSecondes).toBe(42);
    expect(e.message).toBe('Trop de tentatives de connexion. Réessayez dans 42 secondes.');
  });

  it('en-tête insensible à la casse', async () => {
    expect((await avec({ 'retry-after': '7' })).attenteSecondes).toBe(7);
  });

  it('absent ou illisible → null (jamais une valeur inventée)', async () => {
    expect((await avec({})).attenteSecondes).toBeNull();
    expect((await avec({ 'Retry-After': 'bientôt' })).attenteSecondes).toBeNull();
    expect((await avec({ 'Retry-After': '' })).attenteSecondes).toBeNull();
  });

  it('borne la valeur entre 1 et 3600 secondes', async () => {
    expect((await avec({ 'Retry-After': '0' })).attenteSecondes).toBe(1);
    expect((await avec({ 'Retry-After': '999999' })).attenteSecondes).toBe(3600);
  });

  it('accepte une date HTTP (relative à l\'horloge injectée)', async () => {
    const maintenant = Date.UTC(2026, 11, 4, 12, 0, 0);
    const e = await avec({ 'Retry-After': new Date(maintenant + 30_000).toUTCString() }, undefined, { maintenant: () => maintenant });

    expect(e.attenteSecondes).toBe(30);
  });

  it('lireRetryAfter : cas limites', () => {
    const t = Date.UTC(2026, 0, 1);

    expect(lireRetryAfter('15', t)).toBe(15);
    expect(lireRetryAfter(' 15 ', t)).toBe(15);
    expect(lireRetryAfter(null, t)).toBeNull();
    expect(lireRetryAfter(undefined, t)).toBeNull();
    expect(lireRetryAfter('-5', t)).toBeNull();
    expect(lireRetryAfter('1.5', t)).toBeNull();
    expect(lireRetryAfter(new Date(t - 60_000).toUTCString(), t)).toBe(1); // date passée → 1 s
  });
});

describe('401 : session ou identifiants', () => {
  it("requête authentifiée : appelle surNonAuthentifie UNE fois et lève ErreurAuthentification", async () => {
    const surNonAuthentifie = jest.fn();
    const e = await erreurDe(client(fauxFetch(echec(401, 'Non authentifié.')), { surNonAuthentifie }).get('/dashboard'));

    expect(e).toBeInstanceOf(ErreurAuthentification);
    expect(e.genre).toBe('authentification');
    expect(e.statut).toBe(401);
    expect(e.message).toBe(MESSAGES.session);
    expect(surNonAuthentifie).toHaveBeenCalledTimes(1);
  });

  it("route publique (connexion) : un 401 = identifiants refusés, la session n'est PAS invalidée", async () => {
    const surNonAuthentifie = jest.fn();
    const f = fauxFetch(echec(401, 'Ces identifiants ne correspondent pas à nos enregistrements.'));
    const e = await erreurDe(client(f, { surNonAuthentifie }).post('/auth/login', { email: 'a@b.fr' }, { avecToken: false }));

    expect(e).toBeInstanceOf(ErreurAuthentification);
    expect(e.message).toBe('Ces identifiants ne correspondent pas à nos enregistrements.');
    expect(surNonAuthentifie).not.toHaveBeenCalled();
  });

  it("sans token : aucune requête réseau, surNonAuthentifie appelé, ErreurAuthentification", async () => {
    const f = fauxFetch(succes({}));
    const surNonAuthentifie = jest.fn();
    const e = await erreurDe(client(f, { obtenirToken: () => null, surNonAuthentifie }).get('/envois'));

    expect(e).toBeInstanceOf(ErreurAuthentification);
    expect(f).not.toHaveBeenCalled();
    expect(surNonAuthentifie).toHaveBeenCalledTimes(1);
  });
});

describe('token explicite (révocation, déconnexion)', () => {
  it("envoie CE token (et non celui de la session) ; la session n'est pas lue", async () => {
    const f = fauxFetch(succes(null));
    const obtenirToken = jest.fn(() => 'JETON-DE-SESSION');

    await client(f, { obtenirToken }).post('/auth/logout', undefined, { jeton: 'JETON-EXPLICITE' });

    expect((f.mock.calls[0]?.[1].headers as Record<string, string>).Authorization).toBe('Bearer JETON-EXPLICITE');
    expect(obtenirToken).not.toHaveBeenCalled();
  });

  it("fonctionne même sans session, et un 401 n'invalide PAS la session courante", async () => {
    const surNonAuthentifie = jest.fn();
    const f = fauxFetch(echec(401, 'Non authentifié.'));
    const e = await erreurDe(client(f, { obtenirToken: () => null, surNonAuthentifie }).post('/auth/logout', undefined, { jeton: 'DEJA-REVOQUE' }));

    expect(e).toBeInstanceOf(ErreurAuthentification);
    expect(f).toHaveBeenCalledTimes(1);
    expect(surNonAuthentifie).not.toHaveBeenCalled();
  });
});

describe('403, 404, 5xx et autres codes', () => {
  it('403 → ErreurAcces', async () => {
    const e = await erreurDe(client(fauxFetch(echec(403, 'Accès refusé.'))).get('/admin/x'));

    expect(e).toBeInstanceOf(ErreurAcces);
    expect(e.statut).toBe(403);
  });

  it('404 → ErreurIntrouvable avec le message du serveur', async () => {
    const e = await erreurDe(client(fauxFetch(echec(404, 'Aucun envoi trouvé avec ce numéro de suivi.'))).get('/suivi/x', { avecToken: false }));

    expect(e).toBeInstanceOf(ErreurIntrouvable);
    expect(e.message).toBe('Aucun envoi trouvé avec ce numéro de suivi.');
  });

  it("5xx → ErreurServeur au message GÉNÉRIQUE : le texte du serveur (détails techniques) n'est jamais repris", async () => {
    const fuite = 'SQLSTATE[HY000] [2002] Connection refused (Connection: mysql, SQL: select * from users) /var/www/app/Http/Controller.php';
    const e = await erreurDe(client(fauxFetch(echec(500, fuite))).get('/envois'));

    expect(e).toBeInstanceOf(ErreurServeur);
    expect(e.statut).toBe(500);
    expect(e.message).toBe(MESSAGES.serveur);
    expect(`${e.message} ${JSON.stringify(e)} ${String(e)}`).not.toContain('SQLSTATE');
  });

  it('503 avec une page HTML (pas du JSON) → ErreurServeur', async () => {
    const e = await erreurDe(client(fauxFetch(reponse({ status: 503, corps: '<html><body>Service Unavailable</body></html>' }))).get('/envois'));

    expect(e).toBeInstanceOf(ErreurServeur);
    expect(e.statut).toBe(503);
  });

  it('autre 4xx → ErreurHttp (message du serveur, sinon message par défaut)', async () => {
    const avecMessage = await erreurDe(client(fauxFetch(echec(409, 'Conflit détecté.'))).post('/x', {}));
    const sansMessage = await erreurDe(client(fauxFetch(reponse({ status: 418, corps: 'je suis une théière' }))).post('/x', {}));

    expect(avecMessage).toBeInstanceOf(ErreurHttp);
    expect(avecMessage.message).toBe('Conflit détecté.');
    expect(sansMessage.message).toBe(MESSAGES.http);
    expect(sansMessage.statut).toBe(418);
  });

  it("nettoie le message du serveur : caractères de contrôle retirés, longueur bornée", async () => {
    const e = await erreurDe(client(fauxFetch(echec(404, `Introuvable\u0000\u001B[31m${'x'.repeat(500)}`))).get('/x', { avecToken: false }));

    expect(e.message).not.toMatch(/[\u0000-\u001F]/);
    expect(e.message.length).toBeLessThanOrEqual(300);
  });
});

describe('réseau, délai, annulation', () => {
  it("erreur réseau → ErreurReseau au message français ; le texte d'origine (URL, IP) est perdu", async () => {
    const f = fauxFetch(new TypeError('Network request failed: http://192.168.1.19:8000/api/v1/meta/tarifs'));
    const e = await erreurDe(client(f).get('/meta/tarifs', { avecToken: false }));

    expect(e).toBeInstanceOf(ErreurReseau);
    expect(e.genre).toBe('reseau');
    expect(e.statut).toBeNull();
    expect(e.message).toBe(MESSAGES.reseau);
    expect(`${e.message} ${JSON.stringify(e)} ${e.stack ?? ''}`).not.toContain('192.168');
  });

  describe('avec minuteurs simulés', () => {
    beforeEach(() => jest.useFakeTimers());
    afterEach(() => jest.useRealTimers());

    it('délai dépassé (15 s par défaut) → ErreurDelai', async () => {
      const c = client(fetchSansReponse() as unknown as ReturnType<typeof fauxFetch>);
      const attendu = expect(c.get('/envois')).rejects.toBeInstanceOf(ErreurDelai);

      await jest.advanceTimersByTimeAsync(14_999);
      expect(jest.getTimerCount()).toBe(1); // toujours en attente
      await jest.advanceTimersByTimeAsync(2);
      await attendu;
    });

    it('délai configurable par requête', async () => {
      const c = client(fetchSansReponse() as unknown as ReturnType<typeof fauxFetch>);
      const attendu = expect(c.get('/envois', { delaiMs: 500 })).rejects.toBeInstanceOf(ErreurDelai);

      await jest.advanceTimersByTimeAsync(501);
      await attendu;
    });

    it('le minuteur est toujours nettoyé (succès comme échec)', async () => {
      await client(fauxFetch(succes({}))).get('/x');
      expect(jest.getTimerCount()).toBe(0);

      await erreurDe(client(fauxFetch(echec(500, 'x'))).get('/x'));
      expect(jest.getTimerCount()).toBe(0);

      await erreurDe(client(fauxFetch(new TypeError('x'))).get('/x'));
      expect(jest.getTimerCount()).toBe(0);
    });

    it("annulation par l'appelant en cours de requête → ErreurAnnulee (ni réseau, ni délai)", async () => {
      const controleur = new AbortController();
      const c = client(fetchSansReponse() as unknown as ReturnType<typeof fauxFetch>);
      const attendu = expect(c.get('/envois', { signal: controleur.signal })).rejects.toBeInstanceOf(ErreurAnnulee);

      controleur.abort();
      await attendu;
      expect(jest.getTimerCount()).toBe(0);
    });
  });

  it('signal déjà annulé → ErreurAnnulee sans aucune requête', async () => {
    const f = fauxFetch(succes({}));
    const controleur = new AbortController();
    controleur.abort();

    await expect(client(f).get('/x', { signal: controleur.signal })).rejects.toBeInstanceOf(ErreurAnnulee);
    expect(f).not.toHaveBeenCalled();
  });
});

describe('réponses qui ne respectent pas le contrat', () => {
  it.each([
    ['HTML avec un statut 200', reponse({ status: 200, corps: '<html>Bienvenue</html>' })],
    ['JSON sans « success »', reponse({ status: 200, corps: { data: {} } })],
    ['success: false avec un statut 200', reponse({ status: 200, corps: { success: false, message: 'x', data: null, errors: null } })],
    ['succès sans clé « data »', reponse({ status: 200, corps: { success: true, message: 'x', errors: null } })],
    ['corps vide', reponse({ status: 200, corps: '' })],
    ['tableau JSON', reponse({ status: 200, corps: '[1,2]' })],
  ])('%s → ErreurReponseInvalide', async (_cas, r) => {
    const e = await erreurDe(client(fauxFetch(r)).get('/x'));

    expect(e).toBeInstanceOf(ErreurReponseInvalide);
    expect(e.message).toBe(MESSAGES.reponseInvalide);
  });
});

describe('confidentialité : rien de sensible dans les erreurs ni les journaux', () => {
  const JETON = 'SECRET-TOKEN-0123456789';
  const MOT_DE_PASSE = 'MotDePasseTresSecret#42';

  it("aucun appel à console.*, et ni token, ni mot de passe, ni URL dans les erreurs", async () => {
    const espions = (['log', 'info', 'warn', 'error', 'debug'] as const).map((m) => jest.spyOn(console, m).mockImplementation(() => undefined));
    const scenarios = [
      fauxFetch(echec(401, `Non authentifié ${JETON}`)),
      fauxFetch(echec(403, 'Refusé')),
      fauxFetch(echec(422, 'Invalide', { password: [`Le mot de passe ${MOT_DE_PASSE} est invalide`] })),
      fauxFetch(echec(429, 'Trop', null, { 'Retry-After': '5' })),
      fauxFetch(echec(500, `Exception ${JETON} ${MOT_DE_PASSE}`)),
      fauxFetch(new TypeError(`réseau ${BASE} ${JETON}`)),
      fauxFetch(reponse({ status: 200, corps: `<html>${JETON}</html>` })),
    ];

    for (const f of scenarios) {
      const e = await erreurDe(client(f, { obtenirToken: () => JETON }).post('/auth/login', { password: MOT_DE_PASSE }));
      // Le message d'erreur 422 du serveur est, lui, destiné à l'affichage du champ : on exclut seulement les autres canaux.
      const exposition = `${e.message} ${e.name} ${String(e.statut)} ${e.stack?.split('\n')[0] ?? ''}`;

      expect(exposition).not.toContain(JETON);
      expect(exposition).not.toContain(BASE);
      expect(exposition).not.toContain('api.test');
      if (e.genre !== 'validation') expect(JSON.stringify(e)).not.toContain(MOT_DE_PASSE);
    }

    for (const espion of espions) expect(espion).not.toHaveBeenCalled();
    espions.forEach((e) => e.mockRestore());
  });
});

describe('types d\'erreurs', () => {
  it('chaque erreur est une ErreurApi (instanceof fiable) avec un genre', () => {
    const toutes = [
      new ErreurReseau(),
      new ErreurDelai(),
      new ErreurAnnulee(),
      new ErreurAuthentification(),
      new ErreurAcces(),
      new ErreurIntrouvable(),
      new ErreurValidation({}),
      new ErreurLimite(10),
      new ErreurServeur(500),
      new ErreurHttp(409),
      new ErreurReponseInvalide(),
      new ErreurCompteNonClient(),
      new ErreurStockage(),
      new ErreurInconnue(),
    ];

    for (const e of toutes) {
      expect(e).toBeInstanceOf(ErreurApi);
      expect(e).toBeInstanceOf(Error);
      expect(e.message.length).toBeGreaterThan(5);
      expect(e.name).toBe(e.constructor.name);
    }

    expect(new Set(toutes.map((e) => e.genre)).size).toBe(toutes.length);
  });

  it('une exception inconnue devient ErreurInconnue SANS reprendre son message', () => {
    const e = enErreurApi(new Error('détail technique interne'));

    expect(e).toBeInstanceOf(ErreurInconnue);
    expect(messageUtilisateur(new Error('détail technique interne'))).toBe(MESSAGES.inconnue);
    expect(messageUtilisateur('texte')).toBe(MESSAGES.inconnue);
  });

  it('tous les messages par défaut sont du français lisible', () => {
    for (const message of Object.values(MESSAGES)) {
      expect(message).toMatch(/[a-zàâçéèêëîïôûù]/i);
      expect(message).not.toMatch(/\b(error|failed|network|timeout)\b/i);
    }
  });
});
