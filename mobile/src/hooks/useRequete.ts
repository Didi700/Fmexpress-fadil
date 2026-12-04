import { useCallback, useEffect, useRef, useState } from 'react';

import { enErreurApi, estErreurAnnulee, type ErreurApi } from '@/api/errors';

export type EtatRequete<T> =
  | { statut: 'chargement'; donnees: null; erreur: null }
  | { statut: 'pret'; donnees: T; erreur: null }
  | { statut: 'erreur'; donnees: null; erreur: ErreurApi };

/**
 * Exécute une requête au montage (et à chaque changement de `deps`) avec états de chargement.
 *  - La requête précédente est ANNULÉE (AbortSignal) quand une nouvelle démarre ou quand l'écran est quitté.
 *  - Un résultat périmé n'écrase jamais un résultat plus récent.
 *  - Une annulation n'est pas une erreur : rien n'est affiché.
 *  - `recharger()` relance la requête (bouton « Réessayer »).
 *  - `dernieres` = la dernière réponse RÉUSSIE, conservée pendant un rechargement ou après une erreur : un
 *    « tirer pour actualiser » hors ligne n'efface donc pas ce qui est déjà affiché.
 */
export function useRequete<T>(executer: (signal: AbortSignal) => Promise<T>, deps: readonly unknown[] = []) {
  const [etat, setEtat] = useState<EtatRequete<T>>({ statut: 'chargement', donnees: null, erreur: null });
  const [dernieres, setDernieres] = useState<T | null>(null);
  const [version, setVersion] = useState(0);
  const executerRef = useRef(executer);
  executerRef.current = executer;

  useEffect(() => {
    const controleur = new AbortController();
    let actif = true;

    setEtat((courant) => (courant.statut === 'chargement' ? courant : { statut: 'chargement', donnees: null, erreur: null }));

    // « Promise.resolve().then » : une exception synchrone de `executer` devient aussi une erreur d'état.
    Promise.resolve()
      .then(() => executerRef.current(controleur.signal))
      .then((donnees) => {
        if (!actif) return;

        setDernieres(donnees);
        setEtat({ statut: 'pret', donnees, erreur: null });
      })
      .catch((e: unknown) => {
        if (actif && !estErreurAnnulee(e)) setEtat({ statut: 'erreur', donnees: null, erreur: enErreurApi(e) });
      });

    return () => {
      actif = false;
      controleur.abort();
    };
  }, [...deps, version]);

  const recharger = useCallback(() => setVersion((v) => v + 1), []);

  return { ...etat, dernieres, recharger };
}
