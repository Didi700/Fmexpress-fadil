import type { FieldErrors } from '@shared/api';

/**
 * Erreurs typées du client d'API. Chaque erreur a un `genre` (discriminant), un message FRANÇAIS destiné à
 * l'utilisateur et, au plus, le code HTTP. Elles ne contiennent JAMAIS : URL, en-têtes, token, corps de
 * requête ni texte brut d'une réponse (rien de sensible ne peut donc fuiter dans un message ou un journal).
 */

export type GenreErreur =
  | 'configuration'
  | 'reseau'
  | 'delai'
  | 'annulee'
  | 'authentification'
  | 'acces'
  | 'introuvable'
  | 'validation'
  | 'limite'
  | 'serveur'
  | 'http'
  | 'reponse_invalide'
  | 'compte_non_client'
  | 'stockage'
  | 'inconnue';

export const MESSAGES = {
  reseau: 'Impossible de joindre le serveur. Vérifiez votre connexion Internet puis réessayez.',
  delai: 'Le serveur met trop de temps à répondre. Réessayez dans un instant.',
  annulee: 'Opération annulée.',
  session: 'Votre session a expiré. Veuillez vous reconnecter.',
  acces: "Vous n'avez pas accès à cette ressource.",
  introuvable: 'Ressource introuvable.',
  validation: 'Les données envoyées sont invalides.',
  limite: 'Trop de requêtes. Réessayez dans un instant.',
  serveur: 'Le serveur rencontre un problème. Réessayez dans un instant.',
  http: 'La requête a échoué.',
  reponseInvalide: 'Réponse inattendue du serveur. Réessayez dans un instant.',
  inconnue: 'Une erreur inattendue est survenue.',
  compteNonClient: "Cette application est réservée aux clients. Les comptes administrateurs ne peuvent pas s'y connecter.",
  stockage: "Impossible d'enregistrer votre session de façon sécurisée sur cet appareil. Réessayez.",
} as const;

export class ErreurApi extends Error {
  readonly genre: GenreErreur;
  /** Code HTTP, ou null si aucune réponse n'a été reçue (réseau, délai…). */
  readonly statut: number | null;

  constructor(genre: GenreErreur, message: string, statut: number | null = null) {
    super(message);
    // Garantit `instanceof` quelle que soit la transpilation des classes (Hermes, Jest).
    Object.setPrototypeOf(this, new.target.prototype);
    this.name = new.target.name;
    this.genre = genre;
    this.statut = statut;
  }
}

/** Configuration invalide (ex. EXPO_PUBLIC_API_URL) : aucune requête n'a été tentée. */
export class ErreurConfiguration extends ErreurApi {
  constructor(raison: string) {
    super('configuration', raison);
  }
}

/** Aucune réponse : pas de réseau, serveur injoignable, DNS… */
export class ErreurReseau extends ErreurApi {
  constructor() {
    super('reseau', MESSAGES.reseau);
  }
}

/** Délai dépassé sans réponse complète. */
export class ErreurDelai extends ErreurApi {
  constructor() {
    super('delai', MESSAGES.delai);
  }
}

/** Requête annulée par l'application (écran quitté, nouvelle requête…). À ignorer, pas à afficher. */
export class ErreurAnnulee extends ErreurApi {
  constructor() {
    super('annulee', MESSAGES.annulee);
  }
}

/** HTTP 401 : session absente/expirée (requête authentifiée) ou identifiants refusés (connexion). */
export class ErreurAuthentification extends ErreurApi {
  constructor(message: string = MESSAGES.session, statut: number | null = 401) {
    super('authentification', message, statut);
  }
}

/** HTTP 403. */
export class ErreurAcces extends ErreurApi {
  constructor(message: string = MESSAGES.acces) {
    super('acces', message, 403);
  }
}

/** HTTP 404. */
export class ErreurIntrouvable extends ErreurApi {
  constructor(message: string = MESSAGES.introuvable) {
    super('introuvable', message, 404);
  }
}

/**
 * HTTP 422 : erreurs par champ.
 *
 * ⚠ `champs` est indexé par les clés LITTÉRALES du serveur, qui contiennent des points
 * (« articles.0.poids »). Ne jamais les lire comme un chemin : `champs['articles.0.poids']`, jamais
 * `champs.articles[0].poids`, ni split('.'), ni lodash.get.
 */
export class ErreurValidation extends ErreurApi {
  readonly champs: FieldErrors;

  constructor(champs: FieldErrors, message: string = MESSAGES.validation) {
    super('validation', message, 422);
    this.champs = champs;
  }

  /** Premier message d'un champ (clé littérale), ou undefined. */
  premierMessage(cle: string): string | undefined {
    return Object.prototype.hasOwnProperty.call(this.champs, cle) ? this.champs[cle]?.[0] : undefined;
  }
}

/** HTTP 429. `attenteSecondes` vient de l'en-tête Retry-After (null s'il est absent ou illisible). */
export class ErreurLimite extends ErreurApi {
  readonly attenteSecondes: number | null;

  constructor(attenteSecondes: number | null, message: string = MESSAGES.limite) {
    super('limite', message, 429);
    this.attenteSecondes = attenteSecondes;
  }
}

/** HTTP 5xx. Le texte du serveur n'est JAMAIS repris (il pourrait révéler des détails techniques). */
export class ErreurServeur extends ErreurApi {
  constructor(statut: number) {
    super('serveur', MESSAGES.serveur, statut);
  }
}

/** Autre HTTP 4xx. */
export class ErreurHttp extends ErreurApi {
  constructor(statut: number, message: string = MESSAGES.http) {
    super('http', message, statut);
  }
}

/** Réponse reçue mais qui ne respecte pas l'enveloppe { success, message, data, errors }. */
export class ErreurReponseInvalide extends ErreurApi {
  constructor(statut: number | null = null) {
    super('reponse_invalide', MESSAGES.reponseInvalide, statut);
  }
}

/** Connexion réussie côté serveur avec un compte ADMIN / SUPER_ADMIN : refusée, et le token reçu est révoqué. */
export class ErreurCompteNonClient extends ErreurApi {
  constructor() {
    super('compte_non_client', MESSAGES.compteNonClient);
  }
}

/** Le Keychain (expo-secure-store) n'a pas pu enregistrer la session. */
export class ErreurStockage extends ErreurApi {
  constructor() {
    super('stockage', MESSAGES.stockage);
  }
}

export class ErreurInconnue extends ErreurApi {
  constructor() {
    super('inconnue', MESSAGES.inconnue);
  }
}

export const estErreurApi = (e: unknown): e is ErreurApi => e instanceof ErreurApi;
export const estErreurAnnulee = (e: unknown): e is ErreurAnnulee => e instanceof ErreurAnnulee;
export const estErreurValidation = (e: unknown): e is ErreurValidation => e instanceof ErreurValidation;
export const estErreurLimite = (e: unknown): e is ErreurLimite => e instanceof ErreurLimite;

/** Convertit n'importe quelle exception en ErreurApi (le message d'origine, inconnu, n'est jamais repris). */
export function enErreurApi(e: unknown): ErreurApi {
  return e instanceof ErreurApi ? e : new ErreurInconnue();
}

/** Message français à afficher pour une erreur quelconque. */
export function messageUtilisateur(e: unknown): string {
  return enErreurApi(e).message;
}
