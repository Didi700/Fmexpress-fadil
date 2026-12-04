import fs from 'node:fs';
import path from 'node:path';

import { creerClientApi, session, type ClientApi } from '@/api';
import type { SessionStockee, StockageSession } from '@/auth/stockage';

import { echec, reponse, succes } from './fauxFetch';

export const fixture = (nom: string) => JSON.parse(fs.readFileSync(path.resolve(__dirname, `../../../shared/contract/${nom}.json`), 'utf8'));

/** Keychain en mémoire, avec des interrupteurs de panne. Garde une trace de tout ce qui y a été écrit. */
export class StockageMemoire implements StockageSession {
  session: SessionStockee | null = null;
  idInstallation: string | null = null;
  pannesEcriture = false;
  pannesLecture = false;
  /** Toutes les valeurs écrites un jour (pour vérifier qu'aucun mot de passe n'y est passé). */
  historique: string[] = [];

  constructor(initiale: SessionStockee | null = null) {
    this.session = initiale;
  }

  async lire() {
    if (this.pannesLecture) return null;

    return this.session ? { ...this.session } : null;
  }

  async ecrire(s: SessionStockee) {
    if (this.pannesEcriture) throw new Error('Keychain indisponible');

    this.historique.push(JSON.stringify(s));
    this.session = { ...s };
  }

  async effacer() {
    this.session = null;
  }

  async lireIdInstallation() {
    return this.idInstallation;
  }

  async ecrireIdInstallation(id: string) {
    this.historique.push(id);
    this.idInstallation = id;
  }
}

export interface AppelRecu {
  methode: string;
  chemin: string;
  entetes: Record<string, string>;
  corps: unknown;
}

type Gestionnaire = (appel: AppelRecu, numero: number) => Response | Error | Promise<Response | Error>;

/**
 * Faux serveur : « METHODE /chemin » → réponse(s). Plusieurs réponses = renvoyées dans l'ordre (la dernière se répète).
 * Un chemin non prévu fait échouer le test (aucune requête inattendue ne passe inaperçue).
 */
export function fauxServeur(routes: Record<string, Response | Error | Gestionnaire | Array<Response | Error>>) {
  const appels: AppelRecu[] = [];
  const compteurs: Record<string, number> = {};

  const fetchImpl = jest.fn(async (url: string, init: RequestInit) => {
    const chemin = url.replace(/^https?:\/\/[^/]+\/api\/v1/, '').split('?')[0] ?? '';
    const methode = init.method ?? 'GET';
    const cle = `${methode} ${chemin}`;
    const appel: AppelRecu = {
      methode,
      chemin,
      entetes: (init.headers ?? {}) as Record<string, string>,
      corps: init.body ? JSON.parse(init.body as string) : undefined,
    };
    appels.push(appel);

    const route = routes[cle];

    if (route === undefined) throw new Error(`Requête inattendue : ${cle}`);

    const numero = (compteurs[cle] = (compteurs[cle] ?? 0) + 1);
    const resultat = typeof route === 'function' ? route(appel, numero) : Array.isArray(route) ? route[Math.min(numero - 1, route.length - 1)]! : route;

    const final = await resultat;

    if (final instanceof Error) throw final;

    return final;
  });

  return {
    fetchImpl: fetchImpl as unknown as typeof fetch,
    appels,
    appelsVers: (cle: string) => appels.filter((a) => `${a.methode} ${a.chemin}` === cle),
  };
}

/** Client réel branché sur le pont `session` comme en production (token fourni par l'AuthProvider, 401 → déconnexion). */
export function clientDeTest(fetchImpl: typeof fetch): ClientApi {
  return creerClientApi({
    baseUrl: 'http://api.test/api/v1',
    fetchImpl,
    obtenirToken: () => session.obtenirToken(),
    surNonAuthentifie: () => session.surNonAuthentifie(),
  });
}

// ---------- Réponses types ----------

export const utilisateur = (surcharge: Record<string, unknown> = {}) => ({ ...fixture('auth-login').data.user, ...surcharge });

export const charge = (role = 'CLIENT', surcharge: Record<string, unknown> = {}) => ({
  token: '7|JETON-RECU-PAR-LE-SERVEUR-0123456789abcdef',
  token_type: 'Bearer',
  expires_at: '2027-01-01T00:00:00+00:00',
  user: utilisateur({ role }),
  ...surcharge,
});

export const reponseConnexion = (role = 'CLIENT', surcharge: Record<string, unknown> = {}) => succes(charge(role, surcharge), 'Connexion réussie.');
export const reponseMoi = (role = 'CLIENT') => succes(utilisateur({ role }), 'Profil récupéré.');
export const reponseDeconnexion = () => succes(null, 'Déconnexion réussie.');
export const reponseIdentifiantsRefuses = () => echec(401, 'Ces identifiants ne correspondent pas à nos enregistrements.');
export const reponseNonAuthentifie = () => echec(401, 'Non authentifié.');
export { echec, reponse, succes };
