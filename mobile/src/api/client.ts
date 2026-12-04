import type { FieldErrors } from '@shared/api';

import {
  ErreurAcces,
  ErreurAnnulee,
  ErreurApi,
  ErreurAuthentification,
  ErreurDelai,
  ErreurHttp,
  ErreurIntrouvable,
  ErreurLimite,
  ErreurReponseInvalide,
  ErreurReseau,
  ErreurServeur,
  ErreurValidation,
  MESSAGES,
} from './errors';

/**
 * Client d'API UNIQUE de l'application : tout appel réseau passe par ici (garde-fou : __tests__/architecture).
 *
 *  - Enveloppe { success, message, data, errors } déballée ; erreurs typées (voir errors.ts).
 *  - Délai maximal par requête, annulation par AbortSignal.
 *  - Token Bearer ajouté uniquement aux requêtes authentifiées ; un 401 déclenche `surNonAuthentifie`.
 *  - Aucun journal : ni URL, ni en-tête, ni corps, ni token ne sont écrits nulle part.
 */

export const DELAI_PAR_DEFAUT_MS = 15_000;
export const ATTENTE_MIN_S = 1;
export const ATTENTE_MAX_S = 3600;

export type ValeurRequete = string | number | boolean | null | undefined;

export interface OptionsRequete {
  /** Corps JSON (POST, PUT, PATCH). */
  corps?: unknown;
  /** Paramètres d'URL ; les valeurs null, undefined et '' sont ignorées. */
  requete?: Record<string, ValeurRequete>;
  /** false pour les routes publiques (connexion, inscription, suivi, tarifs). Défaut : true. */
  avecToken?: boolean;
  /**
   * Token EXPLICITE à envoyer à la place de celui de la session (ex. révoquer le token d'un compte refusé, ou
   * se déconnecter après avoir vidé la session). Un 401 n'invalide alors pas la session courante.
   */
  jeton?: string;
  signal?: AbortSignal;
  delaiMs?: number;
}

export interface ReponseApi<T> {
  data: T;
  /** Message français du serveur (ex. « Votre envoi a été créé avec succès… »). */
  message: string;
}

export interface ClientApi {
  requete<T>(methode: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE', chemin: string, options?: OptionsRequete): Promise<ReponseApi<T>>;
  get<T>(chemin: string, options?: OptionsRequete): Promise<ReponseApi<T>>;
  post<T>(chemin: string, corps?: unknown, options?: OptionsRequete): Promise<ReponseApi<T>>;
  put<T>(chemin: string, corps?: unknown, options?: OptionsRequete): Promise<ReponseApi<T>>;
  patch<T>(chemin: string, corps?: unknown, options?: OptionsRequete): Promise<ReponseApi<T>>;
  delete<T>(chemin: string, options?: OptionsRequete): Promise<ReponseApi<T>>;
}

export interface OptionsClient {
  /** URL de base validée (voir config/env.ts), sans barre finale. */
  baseUrl: string;
  obtenirToken?: () => string | null | Promise<string | null>;
  surNonAuthentifie?: () => void;
  fetchImpl?: typeof fetch;
  delaiMs?: number;
  /** Horloge (millisecondes) : injectable pour les tests. */
  maintenant?: () => number;
}

// ---------- Outils (exportés pour les tests) ----------

/**
 * Retry-After → secondes entières bornées à [1 ; 3600]. Accepte un nombre de secondes ou une date HTTP.
 * Absent ou illisible → null.
 */
export function lireRetryAfter(valeur: string | null | undefined, maintenant: number = Date.now()): number | null {
  const brut = (valeur ?? '').trim();

  if (brut === '') return null;

  let secondes: number;

  if (/^\d+$/.test(brut)) {
    secondes = parseInt(brut, 10);
  } else {
    // Une date HTTP contient toujours des lettres (jour, mois). Sans cela, « -5 » ou « 1.5 » seraient pris
    // pour des dates par Date.parse : on les refuse.
    if (!/[a-z]/i.test(brut)) return null;

    const date = Date.parse(brut);

    if (Number.isNaN(date)) return null;

    secondes = Math.ceil((date - maintenant) / 1000);
  }

  return Math.min(Math.max(secondes, ATTENTE_MIN_S), ATTENTE_MAX_S);
}

export function construireUrl(baseUrl: string, chemin: string, requete?: Record<string, ValeurRequete>): string {
  const morceaux = Object.entries(requete ?? {})
    .filter(([, v]) => v !== undefined && v !== null && v !== '')
    .map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(String(v))}`);

  return `${baseUrl.replace(/\/+$/, '')}${chemin}${morceaux.length > 0 ? `?${morceaux.join('&')}` : ''}`;
}

const estObjet = (v: unknown): v is Record<string, unknown> => typeof v === 'object' && v !== null && !Array.isArray(v);

/** Message du serveur utilisable à l'écran : texte court, sans caractères de contrôle. */
function messageServeur(valeur: unknown): string | undefined {
  if (typeof valeur !== 'string') return undefined;

  const propre = valeur.replace(/[\u0000-\u001F\u007F]/g, ' ').trim();

  return propre !== '' ? propre.slice(0, 300) : undefined;
}

/** `errors` d'un 422 : clés LITTÉRALES conservées telles quelles (« articles.0.poids »), valeurs = listes de textes. */
function lireChamps(errors: unknown): FieldErrors {
  if (!estObjet(errors)) return {};

  const entrees = Object.entries(errors).flatMap(([cle, messages]): [string, string[]][] => {
    if (!Array.isArray(messages)) return [];

    const textes = messages.filter((m): m is string => typeof m === 'string');

    return textes.length > 0 ? [[cle, textes]] : [];
  });

  // fromEntries crée des propriétés « propres » : une clé « __proto__ » reste inoffensive.
  return Object.fromEntries(entrees);
}

// ---------- Client ----------

export function creerClientApi(options: OptionsClient): ClientApi {
  const fetchImpl = options.fetchImpl ?? ((...args: Parameters<typeof fetch>) => fetch(...args));
  const maintenant = options.maintenant ?? Date.now;

  async function requete<T>(
    methode: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    chemin: string,
    opts: OptionsRequete = {},
  ): Promise<ReponseApi<T>> {
    if (!chemin.startsWith('/')) {
      throw new Error('Le chemin d\'une requête doit commencer par « / ».');
    }

    const jetonExplicite = opts.jeton;
    // Avec un token explicite, la session courante n'intervient pas (ni lecture, ni invalidation sur 401).
    const avecToken = jetonExplicite !== undefined ? false : (opts.avecToken ?? true);
    let token: string | null = jetonExplicite ?? null;

    if (avecToken) {
      token = (await options.obtenirToken?.()) ?? null;

      if (!token) {
        // Pas de session : inutile d'interroger le serveur.
        options.surNonAuthentifie?.();
        throw new ErreurAuthentification();
      }
    }

    if (opts.signal?.aborted) throw new ErreurAnnulee();

    const controleur = new AbortController();
    let delaiDepasse = false;
    const minuteur = setTimeout(() => {
      delaiDepasse = true;
      controleur.abort();
    }, opts.delaiMs ?? options.delaiMs ?? DELAI_PAR_DEFAUT_MS);
    const surAbandon = () => controleur.abort();
    opts.signal?.addEventListener('abort', surAbandon);

    const echecReseau = (): ErreurApi => {
      if (opts.signal?.aborted) return new ErreurAnnulee();

      return delaiDepasse ? new ErreurDelai() : new ErreurReseau();
    };

    try {
      const entetes: Record<string, string> = { Accept: 'application/json' };

      if (token) entetes.Authorization = `Bearer ${token}`;

      const aCorps = opts.corps !== undefined;

      if (aCorps) entetes['Content-Type'] = 'application/json';

      let reponse: Response;
      let texte: string;

      try {
        reponse = await fetchImpl(construireUrl(options.baseUrl, chemin, opts.requete), {
          method: methode,
          headers: entetes,
          body: aCorps ? JSON.stringify(opts.corps) : undefined,
          signal: controleur.signal,
        });
        texte = await reponse.text();
      } catch {
        // Le message d'origine (URL, adresse IP…) est volontairement perdu.
        throw echecReseau();
      }

      return interpreter<T>(reponse.status, texte, (nom) => reponse.headers.get(nom), avecToken);
    } finally {
      clearTimeout(minuteur);
      opts.signal?.removeEventListener('abort', surAbandon);
    }
  }

  function interpreter<T>(
    statut: number,
    texte: string,
    entete: (nom: string) => string | null,
    avecToken: boolean,
  ): ReponseApi<T> {
    let json: unknown;

    try {
      json = texte === '' ? undefined : JSON.parse(texte);
    } catch {
      json = undefined;
    }

    const enveloppe = estObjet(json) && typeof json.success === 'boolean' ? json : null;

    if (statut >= 200 && statut < 300) {
      if (enveloppe && enveloppe.success === true && 'data' in enveloppe) {
        return { data: enveloppe.data as T, message: messageServeur(enveloppe.message) ?? '' };
      }

      throw new ErreurReponseInvalide(statut);
    }

    const message = messageServeur(enveloppe?.message);

    if (statut === 401) {
      // Requête authentifiée : la session n'est plus valable. Route publique (connexion) : identifiants refusés.
      if (avecToken) {
        options.surNonAuthentifie?.();

        throw new ErreurAuthentification();
      }

      throw new ErreurAuthentification(message ?? MESSAGES.session);
    }

    if (statut === 403) throw new ErreurAcces();
    if (statut === 404) throw new ErreurIntrouvable(message);
    if (statut === 422) throw new ErreurValidation(lireChamps(enveloppe?.errors), message);
    if (statut === 429) throw new ErreurLimite(lireRetryAfter(entete('Retry-After'), maintenant()), message);
    if (statut >= 500) throw new ErreurServeur(statut);

    throw new ErreurHttp(statut, message);
  }

  return {
    requete,
    get: (chemin, opts) => requete('GET', chemin, opts),
    post: (chemin, corps, opts) => requete('POST', chemin, { ...opts, corps: corps ?? opts?.corps }),
    put: (chemin, corps, opts) => requete('PUT', chemin, { ...opts, corps: corps ?? opts?.corps }),
    patch: (chemin, corps, opts) => requete('PATCH', chemin, { ...opts, corps: corps ?? opts?.corps }),
    delete: (chemin, opts) => requete('DELETE', chemin, opts),
  };
}
