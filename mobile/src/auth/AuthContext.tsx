import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';

import type { User } from '@shared/user';

import {
  clientApi,
  enErreurApi,
  ErreurAuthentification,
  ErreurCompteNonClient,
  ErreurReponseInvalide,
  ErreurStockage,
  estErreurAnnulee,
  session,
  type ClientApi,
  type ErreurApi,
} from '@/api';
import { lireMoiAvecJeton, revoquerJeton, seConnecter, sInscrire } from '@/api/auth';
import type { AuthPayload } from '@shared/user';
import { construireConnexion, construireInscription, type SaisieInscription } from '@/features/auth/validation';

import { nomAppareil } from './appareil';
import { estExpiree } from './expiration';
import { stockageSecurise, type StockageSession } from './stockage';

/**
 * État d'authentification de l'application.
 *
 *  - Le TOKEN vit uniquement dans le Keychain (expo-secure-store) et dans une variable mémoire non réactive :
 *    il n'est JAMAIS dans l'état React ni dans la valeur du contexte.
 *  - Le MOT DE PASSE n'est jamais conservé : il traverse `connecter` / `inscrire` jusqu'au corps de la requête,
 *    sans être stocké, journalisé ni recopié dans une erreur.
 *  - Au démarrage, un token retrouvé (le Keychain iOS survit parfois à la désinstallation) est TOUJOURS validé
 *    par GET /auth/me avant d'ouvrir l'application.
 *  - Seuls les comptes CLIENT peuvent utiliser l'application : pour un ADMIN / SUPER_ADMIN, le token reçu est
 *    révoqué (POST /auth/logout) AVANT de refuser l'accès, et rien n'est stocké.
 */

export type StatutAuth = 'initialisation' | 'verification_impossible' | 'deconnecte' | 'connecte';
export type MotifDeconnexion = 'session_expiree' | 'compte_non_client' | null;

export interface ValeurAuth {
  statut: StatutAuth;
  utilisateur: User | null;
  /** Pourquoi l'utilisateur est revenu à l'écran de connexion (à afficher une fois). */
  motif: MotifDeconnexion;
  /** Erreur de la vérification de session au démarrage (statut « verification_impossible »). */
  erreurVerification: ErreurApi | null;
  connecter(saisie: { email: string; password: string }): Promise<void>;
  inscrire(saisie: SaisieInscription): Promise<void>;
  deconnecter(): Promise<void>;
  reessayerVerification(): void;
  /** Depuis « verification_impossible » : oublier la session locale et revenir à la connexion. */
  abandonnerSession(): Promise<void>;
  effacerMotif(): void;
}

const AuthContext = createContext<ValeurAuth | null>(null);

interface Props {
  children: ReactNode;
  /** Injectables pour les tests ; par défaut : client partagé, Keychain, horloge système. */
  client?: ClientApi;
  stockage?: StockageSession;
  maintenant?: () => number;
}

const DELAI_REVOCATION_MS = 8000;

export function AuthProvider({ children, client, stockage = stockageSecurise, maintenant = Date.now }: Props) {
  const [statut, setStatut] = useState<StatutAuth>('initialisation');
  const [utilisateur, setUtilisateur] = useState<User | null>(null);
  const [motif, setMotif] = useState<MotifDeconnexion>(null);
  const [erreurVerification, setErreurVerification] = useState<ErreurApi | null>(null);
  const [versionVerification, setVersionVerification] = useState(0);

  // Token et échéance : mémoire non réactive (jamais dans l'état React).
  const jeton = useRef<string | null>(null);
  const echeance = useRef<string | null>(null);

  // Dépendances lues « à chaud » : les fonctions ci-dessous restent stables.
  const dep = useRef({ client, stockage, maintenant });
  dep.current = { client, stockage, maintenant };

  const api = useCallback((): ClientApi => dep.current.client ?? clientApi(), []);

  /** Vide la session (mémoire, état, Keychain). L'interface revient à la connexion immédiatement. */
  const viderSession = useCallback(async (nouveauMotif: MotifDeconnexion) => {
    jeton.current = null;
    echeance.current = null;
    setUtilisateur(null);
    setErreurVerification(null);
    setMotif(nouveauMotif);
    setStatut('deconnecte');

    try {
      await dep.current.stockage.effacer();
    } catch {
      // Rien de plus à faire : la mémoire est déjà vide.
    }
  }, []);

  /** Révoque un token côté serveur, avec UNE nouvelle tentative. Ne lève jamais (best effort). */
  const revoquer = useCallback(
    async (token: string): Promise<boolean> => {
      for (let essai = 0; essai < 2; essai++) {
        try {
          await revoquerJeton(api(), token, DELAI_REVOCATION_MS);

          return true;
        } catch (e) {
          // Un 401 = token déjà invalide : c'est le résultat voulu.
          if (e instanceof ErreurAuthentification) return true;
        }
      }

      return false;
    },
    [api],
  );

  /** Ouvre la session pour un token reçu, ou le révoque et refuse (compte non CLIENT, stockage impossible). */
  const ouvrirSession = useCallback(
    async (payload: AuthPayload) => {
      if (typeof payload?.token !== 'string' || payload.token === '' || !payload.user || typeof payload.user.role !== 'string') {
        throw new ErreurReponseInvalide();
      }

      const { token, expires_at: expireLe, user } = payload;

      if (user.role !== 'CLIENT') {
        await revoquer(token); // AVANT de refuser : le token n'est jamais stocké ni conservé
        throw new ErreurCompteNonClient();
      }

      try {
        await dep.current.stockage.ecrire({ token, expireLe: expireLe ?? null });
      } catch {
        await revoquer(token);
        await dep.current.stockage.effacer().catch(() => undefined);
        throw new ErreurStockage();
      }

      jeton.current = token;
      echeance.current = expireLe ?? null;
      setUtilisateur(user);
      setErreurVerification(null);
      setMotif(null);
      setStatut('connecte');
    },
    [revoquer],
  );

  // 1) Pont avec le client d'API : token fourni à chaque requête (null si expiré), et réaction aux 401.
  useEffect(() => {
    session.definirFournisseurToken(() => {
      if (!jeton.current || estExpiree(echeance.current, dep.current.maintenant())) return null;

      return jeton.current;
    });

    session.definirSurNonAuthentifie(() => {
      // Plusieurs requêtes peuvent recevoir un 401 en même temps : une seule déconnexion.
      if (jeton.current !== null) void viderSession('session_expiree');
    });

    return () => session.reinitialiser();
  }, [viderSession]);

  // 2) Démarrage : validation de la session retrouvée dans le Keychain.
  useEffect(() => {
    const controleur = new AbortController();
    let actif = true;

    async function verifier() {
      setStatut('initialisation');
      setErreurVerification(null);

      const stockee = await dep.current.stockage.lire();

      if (!actif) return;

      if (!stockee) {
        setStatut('deconnecte');

        return;
      }

      if (estExpiree(stockee.expireLe, dep.current.maintenant())) {
        await viderSession('session_expiree');

        return;
      }

      try {
        const moi = await lireMoiAvecJeton(api(), stockee.token, controleur.signal);

        if (!actif) return;

        if (moi.role !== 'CLIENT') {
          await revoquer(stockee.token);
          await viderSession('compte_non_client');

          return;
        }

        jeton.current = stockee.token;
        echeance.current = stockee.expireLe;
        setUtilisateur(moi);
        setStatut('connecte');
      } catch (e) {
        if (!actif || estErreurAnnulee(e)) return;

        if (e instanceof ErreurAuthentification) {
          // Token périmé, révoqué, ou laissé par une installation précédente.
          await viderSession('session_expiree');

          return;
        }

        // Réseau coupé, serveur en panne… : impossible de vérifier. On ne présume de rien (ni ouvert, ni effacé).
        setErreurVerification(enErreurApi(e));
        setStatut('verification_impossible');
      }
    }

    void verifier();

    return () => {
      actif = false;
      controleur.abort();
    };
  }, [versionVerification, api, revoquer, viderSession]);

  const connecter = useCallback(
    async (saisie: { email: string; password: string }) => {
      const client = api();
      const nom = await nomAppareil(dep.current.stockage);

      await ouvrirSession(await seConnecter(client, construireConnexion(saisie, nom)));
    },
    [api, ouvrirSession],
  );

  const inscrire = useCallback(
    async (saisie: SaisieInscription) => {
      const client = api();
      const nom = await nomAppareil(dep.current.stockage);

      await ouvrirSession(await sInscrire(client, construireInscription(saisie, nom)));
    },
    [api, ouvrirSession],
  );

  const deconnecter = useCallback(async () => {
    const aRevoquer = jeton.current;

    await viderSession(null); // l'écran de connexion s'affiche sans attendre le serveur

    if (aRevoquer) {
      try {
        await revoquerJeton(api(), aRevoquer, 5000);
      } catch {
        // Hors ligne : la session locale est déjà détruite ; le token expirera côté serveur.
      }
    }
  }, [api, viderSession]);

  const abandonnerSession = useCallback(async () => {
    const reste = await dep.current.stockage.lire().catch(() => null);

    await viderSession(null);

    if (reste) await revoquer(reste.token);
  }, [revoquer, viderSession]);

  const valeur = useMemo<ValeurAuth>(
    () => ({
      statut,
      utilisateur,
      motif,
      erreurVerification,
      connecter,
      inscrire,
      deconnecter,
      reessayerVerification: () => setVersionVerification((v) => v + 1),
      abandonnerSession,
      effacerMotif: () => setMotif(null),
    }),
    [statut, utilisateur, motif, erreurVerification, connecter, inscrire, deconnecter, abandonnerSession],
  );

  return <AuthContext.Provider value={valeur}>{children}</AuthContext.Provider>;
}

export function useAuth(): ValeurAuth {
  const valeur = useContext(AuthContext);

  if (!valeur) throw new Error("useAuth() doit être utilisé à l'intérieur de <AuthProvider>.");

  return valeur;
}
