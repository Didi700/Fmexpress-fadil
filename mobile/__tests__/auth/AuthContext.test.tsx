import { act, render, screen, waitFor } from '@testing-library/react-native';
import { Text } from 'react-native';

import {
  ErreurAuthentification,
  ErreurCompteNonClient,
  ErreurLimite,
  ErreurReponseInvalide,
  ErreurStockage,
  ErreurValidation,
  type ClientApi,
} from '@/api';
import { AuthProvider, useAuth, type ValeurAuth } from '@/auth/AuthContext';

import {
  StockageMemoire,
  charge,
  clientDeTest,
  echec,
  fauxServeur,
  reponseConnexion,
  reponseDeconnexion,
  reponseIdentifiantsRefuses,
  reponseMoi,
  reponseNonAuthentifie,
  succes,
} from '../helpers/authTest';

const JETON = '7|JETON-RECU-PAR-LE-SERVEUR-0123456789abcdef';
const MOT_DE_PASSE = 'MotDePasseTresSecret#42';
const MAINTENANT = Date.UTC(2026, 11, 4, 12, 0, 0);
const BASE_API = '/api/v1';

let ctx!: ValeurAuth;

function Capture() {
  ctx = useAuth();

  return <Text testID="statut">{ctx.statut}</Text>;
}

const statut = () => screen.getByTestId('statut').props.children;

interface Options {
  serveur: ReturnType<typeof fauxServeur>;
  stockage?: StockageMemoire;
  horloge?: { t: number };
}

async function monter({ serveur, stockage = new StockageMemoire(), horloge = { t: MAINTENANT } }: Options) {
  const client: ClientApi = clientDeTest(serveur.fetchImpl);

  await render(
    <AuthProvider client={client} stockage={stockage} maintenant={() => horloge.t}>
      <Capture />
    </AuthProvider>,
  );

  return { client, stockage, horloge };
}

const sessionStockee = (surcharge = {}) => ({ token: JETON, expireLe: '2027-01-01T00:00:00+00:00', ...surcharge });
const saisie = { email: 'Awa@Example.com ', password: MOT_DE_PASSE };

describe('démarrage : la session du Keychain est TOUJOURS validée par GET /auth/me', () => {
  it('sans session stockée : déconnecté, aucune requête', async () => {
    const serveur = fauxServeur({});
    await monter({ serveur });

    await waitFor(() => expect(statut()).toBe('deconnecte'));
    expect(serveur.appels).toHaveLength(0);
    expect(ctx.motif).toBeNull();
  });

  it('session valide : GET /auth/me avec le token stocké, puis connecté', async () => {
    const serveur = fauxServeur({ 'GET /auth/me': reponseMoi() });
    await monter({ serveur, stockage: new StockageMemoire(sessionStockee()) });

    await waitFor(() => expect(statut()).toBe('connecte'));
    expect(serveur.appels).toHaveLength(1);
    expect(serveur.appels[0]?.entetes.Authorization).toBe(`Bearer ${JETON}`);
    expect(ctx.utilisateur?.prenom).toBe('Awa');
  });

  it("jamais « connecté » avant la réponse de /auth/me (écran de chargement pendant la vérification)", async () => {
    let finir: () => void = () => undefined;
    const fetchImpl = jest.fn(() => new Promise<Response>((r) => (finir = () => r(reponseMoi())))) as unknown as typeof fetch;
    const client = clientDeTest(fetchImpl);

    await render(
      <AuthProvider client={client} stockage={new StockageMemoire(sessionStockee())} maintenant={() => MAINTENANT}>
        <Capture />
      </AuthProvider>,
    );

    expect(statut()).toBe('initialisation');
    expect(ctx.utilisateur).toBeNull();

    await act(async () => finir());
    expect(statut()).toBe('connecte');
  });

  it('session expirée localement (30 jours) : effacée, retour à la connexion, aucune requête', async () => {
    const serveur = fauxServeur({});
    const stockage = new StockageMemoire(sessionStockee({ expireLe: '2026-12-01T00:00:00+00:00' }));
    await monter({ serveur, stockage });

    await waitFor(() => expect(statut()).toBe('deconnecte'));
    expect(ctx.motif).toBe('session_expiree');
    expect(stockage.session).toBeNull();
    expect(serveur.appels).toHaveLength(0);
  });

  it("token laissé par une installation précédente (401 sur /auth/me) : effacé, retour à la connexion", async () => {
    const serveur = fauxServeur({ 'GET /auth/me': reponseNonAuthentifie() });
    const stockage = new StockageMemoire(sessionStockee());
    await monter({ serveur, stockage });

    await waitFor(() => expect(statut()).toBe('deconnecte'));
    expect(ctx.motif).toBe('session_expiree');
    expect(stockage.session).toBeNull();
  });

  it("réseau coupé : « verification_impossible », session conservée (ni ouverte, ni effacée), puis « Réessayer »", async () => {
    let enLigne = false;
    const serveur = fauxServeur({ 'GET /auth/me': () => (enLigne ? reponseMoi() : new TypeError('Network request failed')) });
    const stockage = new StockageMemoire(sessionStockee());
    await monter({ serveur, stockage });

    await waitFor(() => expect(statut()).toBe('verification_impossible'));
    expect(ctx.erreurVerification?.genre).toBe('reseau');
    expect(ctx.utilisateur).toBeNull();
    expect(stockage.session).not.toBeNull();

    enLigne = true;
    await act(async () => ctx.reessayerVerification());
    await waitFor(() => expect(statut()).toBe('connecte'));
  });

  it('serveur en panne (500) : « verification_impossible » également', async () => {
    const serveur = fauxServeur({ 'GET /auth/me': echec(500, 'Exception interne') });
    await monter({ serveur, stockage: new StockageMemoire(sessionStockee()) });

    await waitFor(() => expect(statut()).toBe('verification_impossible'));
    expect(ctx.erreurVerification?.genre).toBe('serveur');
  });

  it("« abandonnerSession » : efface la session locale, tente de révoquer le token, retour à la connexion", async () => {
    const serveur = fauxServeur({ 'GET /auth/me': new TypeError('hors ligne'), 'POST /auth/logout': reponseDeconnexion() });
    const stockage = new StockageMemoire(sessionStockee());
    await monter({ serveur, stockage });
    await waitFor(() => expect(statut()).toBe('verification_impossible'));

    await act(async () => ctx.abandonnerSession());

    expect(statut()).toBe('deconnecte');
    expect(stockage.session).toBeNull();
    expect(serveur.appelsVers('POST /auth/logout')[0]?.entetes.Authorization).toBe(`Bearer ${JETON}`);
  });

  it("compte ADMIN retrouvé dans le Keychain : token révoqué, session effacée, accès refusé", async () => {
    const serveur = fauxServeur({ 'GET /auth/me': reponseMoi('ADMIN'), 'POST /auth/logout': reponseDeconnexion() });
    const stockage = new StockageMemoire(sessionStockee());
    await monter({ serveur, stockage });

    await waitFor(() => expect(statut()).toBe('deconnecte'));
    expect(ctx.motif).toBe('compte_non_client');
    expect(stockage.session).toBeNull();
    expect(serveur.appelsVers('POST /auth/logout')[0]?.entetes.Authorization).toBe(`Bearer ${JETON}`);
  });
});

describe('connexion', () => {
  it("succès : e-mail normalisé, device_name « ios-… », aucun token envoyé, session stockée, connecté", async () => {
    const serveur = fauxServeur({ 'POST /auth/login': reponseConnexion() });
    const { stockage } = await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));

    await act(async () => ctx.connecter(saisie));

    const [appel] = serveur.appelsVers('POST /auth/login');
    expect(appel?.corps).toMatchObject({ email: 'awa@example.com', password: MOT_DE_PASSE });
    expect((appel?.corps as { device_name: string }).device_name).toMatch(/^ios-[a-z0-9]{8}$/);
    expect(appel?.entetes).not.toHaveProperty('Authorization');

    expect(statut()).toBe('connecte');
    expect(ctx.utilisateur?.role).toBe('CLIENT');
    expect(stockage.session).toEqual({ token: JETON, expireLe: '2027-01-01T00:00:00+00:00' });
  });

  it('le token reçu est ensuite envoyé sur les requêtes authentifiées', async () => {
    const serveur = fauxServeur({ 'POST /auth/login': reponseConnexion(), 'GET /dashboard': succes({}) });
    const { client } = await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));
    await act(async () => ctx.connecter(saisie));

    await client.get('/dashboard');

    expect(serveur.appelsVers('GET /dashboard')[0]?.entetes.Authorization).toBe(`Bearer ${JETON}`);
  });

  it("identifiants refusés (401) : message du serveur, rien n'est stocké, la session n'est PAS invalidée", async () => {
    const serveur = fauxServeur({ 'POST /auth/login': reponseIdentifiantsRefuses() });
    const { stockage } = await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));

    let erreur: unknown;
    await act(async () => {
      erreur = await ctx.connecter(saisie).catch((e) => e);
    });

    expect(erreur).toBeInstanceOf(ErreurAuthentification);
    expect((erreur as Error).message).toBe('Ces identifiants ne correspondent pas à nos enregistrements.');
    expect(statut()).toBe('deconnecte');
    expect(ctx.motif).toBeNull();
    expect(stockage.session).toBeNull();
  });

  it('422 : les erreurs par champ remontent (clés littérales)', async () => {
    const serveur = fauxServeur({ 'POST /auth/login': echec(422, 'Les données envoyées sont invalides.', { email: ["L'adresse e-mail n'est pas valide."] }) });
    await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));

    let erreur: unknown;
    await act(async () => {
      erreur = await ctx.connecter(saisie).catch((e) => e);
    });

    expect(erreur).toBeInstanceOf(ErreurValidation);
    expect((erreur as ErreurValidation).premierMessage('email')).toBe("L'adresse e-mail n'est pas valide.");
  });

  it('429 : ErreurLimite avec le Retry-After du serveur', async () => {
    const serveur = fauxServeur({ 'POST /auth/login': echec(429, 'Trop de tentatives de connexion. Réessayez dans 38 secondes.', null, { 'Retry-After': '38' }) });
    await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));

    let erreur: unknown;
    await act(async () => {
      erreur = await ctx.connecter(saisie).catch((e) => e);
    });

    expect(erreur).toBeInstanceOf(ErreurLimite);
    expect((erreur as ErreurLimite).attenteSecondes).toBe(38);
  });

  it('expires_at null : session ouverte, jamais expirée localement', async () => {
    const serveur = fauxServeur({ 'POST /auth/login': reponseConnexion('CLIENT', { expires_at: null }), 'GET /dashboard': succes({}) });
    const { stockage, horloge, client } = await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));
    await act(async () => ctx.connecter(saisie));

    expect(stockage.session?.expireLe).toBeNull();

    horloge.t += 10 * 365 * 86_400_000;
    await client.get('/dashboard');
    expect(statut()).toBe('connecte');
  });

  it('réponse sans token ou sans utilisateur : ErreurReponseInvalide, rien de stocké', async () => {
    for (const mauvaise of [{ ...charge(), token: '' }, { ...charge(), user: null }, { ...charge(), token: undefined }]) {
      const serveur = fauxServeur({ 'POST /auth/login': succes(mauvaise) });
      const { stockage } = await monter({ serveur });
      await waitFor(() => expect(statut()).toBe('deconnecte'));

      let erreur: unknown;
      await act(async () => {
        erreur = await ctx.connecter(saisie).catch((e) => e);
      });

      expect(erreur).toBeInstanceOf(ErreurReponseInvalide);
      expect(stockage.session).toBeNull();
      expect(statut()).toBe('deconnecte');
    }
  });
});

describe('refus des comptes ADMIN et SUPER_ADMIN : le token reçu est révoqué AVANT le refus', () => {
  it.each(['ADMIN', 'SUPER_ADMIN'])('%s : POST /auth/logout avec CE token, puis ErreurCompteNonClient ; rien de stocké', async (role) => {
    const serveur = fauxServeur({ 'POST /auth/login': reponseConnexion(role), 'POST /auth/logout': reponseDeconnexion() });
    const { stockage } = await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));

    let erreur: unknown;
    await act(async () => {
      erreur = await ctx.connecter(saisie).catch((e) => e);
    });

    expect(erreur).toBeInstanceOf(ErreurCompteNonClient);
    expect((erreur as Error).message).toContain('réservée aux clients');
    expect(serveur.appels.map((a) => `${a.methode} ${a.chemin}`)).toEqual(['POST /auth/login', 'POST /auth/logout']);
    expect(serveur.appelsVers('POST /auth/logout')[0]?.entetes.Authorization).toBe(`Bearer ${JETON}`);
    expect(stockage.session).toBeNull();
    expect(stockage.historique.join(' ')).not.toContain(JETON);
    expect(statut()).toBe('deconnecte');
    expect(ctx.utilisateur).toBeNull();
  });

  it('révocation en échec : une seconde tentative, puis refus quand même (le token n\'est jamais gardé)', async () => {
    const serveur = fauxServeur({ 'POST /auth/login': reponseConnexion('ADMIN'), 'POST /auth/logout': new TypeError('réseau') });
    const { stockage } = await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));

    let erreur: unknown;
    await act(async () => {
      erreur = await ctx.connecter(saisie).catch((e) => e);
    });

    expect(serveur.appelsVers('POST /auth/logout')).toHaveLength(2);
    expect(erreur).toBeInstanceOf(ErreurCompteNonClient);
    expect(stockage.session).toBeNull();
  });

  it('révocation qui réussit à la seconde tentative : exactement 2 appels', async () => {
    const serveur = fauxServeur({ 'POST /auth/login': reponseConnexion('ADMIN'), 'POST /auth/logout': [echec(503, 'indisponible'), reponseDeconnexion()] });
    await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));

    await act(async () => {
      await ctx.connecter(saisie).catch(() => undefined);
    });

    expect(serveur.appelsVers('POST /auth/logout')).toHaveLength(2);
  });
});

describe('Keychain impossible à écrire', () => {
  it('le token est révoqué côté serveur, rien n\'est conservé, ErreurStockage', async () => {
    const serveur = fauxServeur({ 'POST /auth/login': reponseConnexion(), 'POST /auth/logout': reponseDeconnexion() });
    const stockage = new StockageMemoire();
    stockage.pannesEcriture = true;
    await monter({ serveur, stockage });
    await waitFor(() => expect(statut()).toBe('deconnecte'));

    let erreur: unknown;
    await act(async () => {
      erreur = await ctx.connecter(saisie).catch((e) => e);
    });

    expect(erreur).toBeInstanceOf(ErreurStockage);
    expect(serveur.appelsVers('POST /auth/logout')[0]?.entetes.Authorization).toBe(`Bearer ${JETON}`);
    expect(statut()).toBe('deconnecte');
    expect(stockage.session).toBeNull();
  });
});

describe('inscription', () => {
  const inscription = { prenom: 'Awa', nom: 'Dossou', email: 'Awa@Example.com', telephone: '', password: MOT_DE_PASSE, confirmation: MOT_DE_PASSE };

  it('succès : corps complet sans rôle, session ouverte', async () => {
    const serveur = fauxServeur({ 'POST /auth/register': reponseConnexion() });
    const { stockage } = await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));

    await act(async () => ctx.inscrire(inscription));

    const corps = serveur.appelsVers('POST /auth/register')[0]?.corps as Record<string, unknown>;
    expect(corps).toMatchObject({ prenom: 'Awa', nom: 'Dossou', email: 'awa@example.com', password: MOT_DE_PASSE, password_confirmation: MOT_DE_PASSE });
    expect(corps).not.toHaveProperty('role');
    expect(corps).not.toHaveProperty('telephone');
    expect(String(corps.device_name)).toMatch(/^ios-[a-z0-9]{8}$/);
    expect(statut()).toBe('connecte');
    expect(stockage.session?.token).toBe(JETON);
  });

  it('e-mail déjà utilisé (422) : message sous le champ « email »', async () => {
    const serveur = fauxServeur({ 'POST /auth/register': echec(422, 'Les données envoyées sont invalides.', { email: ['Cette adresse e-mail est déjà utilisée.'] }) });
    await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));

    let erreur: unknown;
    await act(async () => {
      erreur = await ctx.inscrire(inscription).catch((e) => e);
    });

    expect((erreur as ErreurValidation).premierMessage('email')).toBe('Cette adresse e-mail est déjà utilisée.');
    expect(statut()).toBe('deconnecte');
  });
});

describe('déconnexion', () => {
  async function connecte(routes = {}) {
    const serveur = fauxServeur({ 'GET /auth/me': reponseMoi(), 'POST /auth/logout': reponseDeconnexion(), 'GET /dashboard': succes({}), ...routes });
    const monte = await monter({ serveur, stockage: new StockageMemoire(sessionStockee()) });
    await waitFor(() => expect(statut()).toBe('connecte'));

    return { serveur, ...monte };
  }

  it("retour immédiat à la connexion, Keychain vidé, puis révocation du token côté serveur", async () => {
    const { serveur, stockage } = await connecte();

    await act(async () => ctx.deconnecter());

    expect(statut()).toBe('deconnecte');
    expect(ctx.utilisateur).toBeNull();
    expect(ctx.motif).toBeNull();
    expect(stockage.session).toBeNull();
    expect(serveur.appelsVers('POST /auth/logout')[0]?.entetes.Authorization).toBe(`Bearer ${JETON}`);
  });

  it("l'écran de connexion s'affiche sans attendre la réponse du serveur", async () => {
    let finir: () => void = () => undefined;
    const { serveur } = await connecte({ 'POST /auth/logout': () => reponseDeconnexion() });
    const fetchOriginal = serveur.fetchImpl;
    (serveur.fetchImpl as unknown as jest.Mock).mockImplementation((url: string, init: RequestInit) =>
      url.endsWith('/auth/logout') ? new Promise<Response>((r) => (finir = () => r(reponseDeconnexion()))) : (fetchOriginal as unknown as (u: string, i: RequestInit) => Promise<Response>)(url, init),
    );

    let fin!: Promise<void>;
    await act(async () => {
      fin = ctx.deconnecter();
    });

    expect(statut()).toBe('deconnecte'); // déjà déconnecté alors que le serveur n'a pas répondu
    await act(async () => {
      finir();
      await fin;
    });
  });

  it('hors ligne : déconnecté quand même, sans erreur', async () => {
    const { stockage } = await connecte({ 'POST /auth/logout': new TypeError('hors ligne') });

    await act(async () => {
      await expect(ctx.deconnecter()).resolves.toBeUndefined();
    });

    expect(statut()).toBe('deconnecte');
    expect(stockage.session).toBeNull();
  });

  it("après déconnexion, plus aucune requête authentifiée ne part (pas de token)", async () => {
    const { serveur, client } = await connecte();
    await act(async () => ctx.deconnecter());
    const avant = serveur.appels.length;

    await expect(client.get('/dashboard')).rejects.toBeInstanceOf(ErreurAuthentification);
    expect(serveur.appels).toHaveLength(avant);
  });
});

describe('401 et expiration pendant l\'utilisation', () => {
  async function connecte(routes = {}, horloge = { t: MAINTENANT }, expireLe = '2027-01-01T00:00:00+00:00') {
    const serveur = fauxServeur({ 'GET /auth/me': reponseMoi(), 'GET /dashboard': succes({}), ...routes });
    const stockage = new StockageMemoire(sessionStockee({ expireLe }));
    const monte = await monter({ serveur, stockage, horloge });
    await waitFor(() => expect(statut()).toBe('connecte'));

    return { ...monte, serveur };
  }

  it('un 401 sur une requête authentifiée renvoie à la connexion, avec le motif, session effacée', async () => {
    const { client, stockage } = await connecte({ 'GET /dashboard': reponseNonAuthentifie() });

    await act(async () => {
      await client.get('/dashboard').catch(() => undefined);
    });

    expect(statut()).toBe('deconnecte');
    expect(ctx.motif).toBe('session_expiree');
    expect(ctx.utilisateur).toBeNull();
    expect(stockage.session).toBeNull();
  });

  it('plusieurs 401 simultanés : une seule déconnexion', async () => {
    const { client, stockage } = await connecte({ 'GET /dashboard': reponseNonAuthentifie() });
    const effacer = jest.spyOn(stockage, 'effacer');

    await act(async () => {
      await Promise.all([client.get('/dashboard').catch(() => 0), client.get('/dashboard').catch(() => 0), client.get('/dashboard').catch(() => 0)]);
    });

    expect(statut()).toBe('deconnecte');
    expect(effacer).toHaveBeenCalledTimes(1);
  });

  it("expiration en cours d'usage : la requête suivante n'est PAS envoyée et on revient à la connexion", async () => {
    const { client, serveur, horloge, stockage } = await connecte({}, { t: MAINTENANT }, '2026-12-05T00:00:00+00:00');

    await client.get('/dashboard'); // encore valide
    expect(serveur.appelsVers('GET /dashboard')).toHaveLength(1);

    horloge.t = Date.UTC(2026, 11, 5, 0, 0, 1);
    await act(async () => {
      await client.get('/dashboard').catch(() => undefined);
    });

    expect(serveur.appelsVers('GET /dashboard')).toHaveLength(1); // aucune requête avec un token périmé
    expect(statut()).toBe('deconnecte');
    expect(ctx.motif).toBe('session_expiree');
    expect(stockage.session).toBeNull();
  });

  it('on peut se reconnecter après une déconnexion forcée (le motif disparaît)', async () => {
    const { client } = await connecte({ 'GET /dashboard': reponseNonAuthentifie(), 'POST /auth/login': reponseConnexion() });
    await act(async () => {
      await client.get('/dashboard').catch(() => undefined);
    });
    expect(ctx.motif).toBe('session_expiree');

    await act(async () => ctx.connecter(saisie));

    expect(statut()).toBe('connecte');
    expect(ctx.motif).toBeNull();
  });
});

describe('confidentialité : mot de passe et token', () => {
  const valeurSerialisable = () => JSON.stringify(Object.fromEntries(Object.entries(ctx).filter(([, v]) => typeof v !== 'function')));

  it("ni le token ni le mot de passe ne sont dans l'état global (contexte)", async () => {
    const serveur = fauxServeur({ 'POST /auth/login': reponseConnexion() });
    await monter({ serveur });
    await waitFor(() => expect(statut()).toBe('deconnecte'));
    await act(async () => ctx.connecter(saisie));

    expect(statut()).toBe('connecte');
    expect(valeurSerialisable()).not.toContain(JETON);
    expect(valeurSerialisable()).not.toContain('JETON-RECU');
    expect(valeurSerialisable()).not.toContain(MOT_DE_PASSE);
    expect(Object.keys(ctx).join(' ')).not.toMatch(/token|jeton|password|motdepasse/i);
  });

  it("le mot de passe n'est ni dans le Keychain, ni dans les erreurs, ni dans les journaux (succès, refus, échec)", async () => {
    const espions = (['log', 'info', 'warn', 'error', 'debug'] as const).map((m) => jest.spyOn(console, m).mockImplementation(() => undefined));
    const scenarios: Array<[string, Record<string, unknown>]> = [
      ['refus', { 'POST /auth/login': reponseIdentifiantsRefuses() }],
      ['réseau', { 'POST /auth/login': new TypeError(`réseau ${MOT_DE_PASSE}`) }],
      ['serveur', { 'POST /auth/login': echec(500, `Exception ${MOT_DE_PASSE}`) }],
      ['admin', { 'POST /auth/login': reponseConnexion('ADMIN'), 'POST /auth/logout': reponseDeconnexion() }],
      ['succès', { 'POST /auth/login': reponseConnexion() }],
    ];

    for (const [, routes] of scenarios) {
      const serveur = fauxServeur(routes as never);
      const { stockage } = await monter({ serveur });
      await waitFor(() => expect(statut()).toBe('deconnecte'));

      let erreur: unknown;
      await act(async () => {
        erreur = await ctx.connecter(saisie).catch((e) => e);
      });

      expect(stockage.historique.join(' ')).not.toContain(MOT_DE_PASSE);
      expect(JSON.stringify(stockage.session)).not.toContain(MOT_DE_PASSE);
      expect(valeurSerialisable()).not.toContain(MOT_DE_PASSE);

      if (erreur) {
        const e = erreur as Error;
        expect(`${e.message} ${e.name} ${JSON.stringify(e)} ${e.stack?.split('\n')[0]}`).not.toContain(MOT_DE_PASSE);
      }

      // Le mot de passe ne voyage que dans le CORPS de la requête de connexion, jamais dans un en-tête.
      for (const appel of serveur.appels) expect(JSON.stringify(appel.entetes)).not.toContain(MOT_DE_PASSE);
    }

    for (const espion of espions) expect(espion).not.toHaveBeenCalled();
    espions.forEach((e) => e.mockRestore());
  });
});

void BASE_API;
