import { createContext, useContext, useMemo, type ReactNode } from 'react';

import { clientApi, type ClientApi, type ErreurApi } from '@/api';
import { lireReferentiels, type Referentiels } from '@/api/meta';
import { IDENTITE_PAR_DEFAUT, type Identite } from '@/config/identite';
import { useRequete } from '@/hooks/useRequete';

export interface ValeurMeta {
  statut: 'chargement' | 'pret' | 'erreur';
  /** Libellés, délais et codes venus de GET /meta/tarifs (jamais de tarifs). null tant qu'ils ne sont pas chargés. */
  referentiels: Referentiels | null;
  erreur: ErreurApi | null;
  /** Identité de la marque : celle de l'API, ou la valeur de repli tant qu'elle n'est pas chargée. */
  identite: Identite;
  recharger: () => void;
}

const MetaContext = createContext<ValeurMeta | null>(null);

interface Props {
  children: ReactNode;
  /** Client injectable (tests) ; par défaut le client partagé de l'application. */
  client?: ClientApi;
}

/** Charge GET /meta/tarifs une fois au démarrage (et à la demande via `recharger`). */
export function MetaProvider({ children, client }: Props) {
  const requete = useRequete((signal) => lireReferentiels(client ?? clientApi(), signal), [client]);

  const valeur = useMemo<ValeurMeta>(() => {
    const referentiels = requete.statut === 'pret' ? requete.donnees : null;

    return {
      statut: requete.statut,
      referentiels,
      erreur: requete.erreur,
      identite: referentiels?.identite ?? IDENTITE_PAR_DEFAUT,
      recharger: requete.recharger,
    };
  }, [requete.statut, requete.donnees, requete.erreur, requete.recharger]);

  return <MetaContext.Provider value={valeur}>{children}</MetaContext.Provider>;
}

export function useMeta(): ValeurMeta {
  const valeur = useContext(MetaContext);

  if (!valeur) throw new Error('useMeta() doit être utilisé à l\'intérieur de <MetaProvider>.');

  return valeur;
}
