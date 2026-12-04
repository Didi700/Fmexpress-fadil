import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Compte à rebours (ex. Retry-After d'un 429). Basé sur une ÉCHÉANCE (date de fin) et non sur un décompte
 * seconde par seconde : reste exact même si l'application passe en arrière-plan.
 */
export function useCompteARebours(maintenant: () => number = Date.now) {
  const [restant, setRestant] = useState(0);
  const fin = useRef(0);
  const horloge = useRef(maintenant);
  horloge.current = maintenant;

  const demarrer = useCallback((secondes: number) => {
    fin.current = horloge.current() + secondes * 1000;
    setRestant(secondes);
  }, []);

  const arreter = useCallback(() => {
    fin.current = 0;
    setRestant(0);
  }, []);

  useEffect(() => {
    if (restant <= 0) return undefined;

    const minuteur = setInterval(() => {
      const reste = Math.ceil((fin.current - horloge.current()) / 1000);

      setRestant(reste > 0 ? reste : 0);
    }, 250);

    return () => clearInterval(minuteur);
  }, [restant > 0]); // le minuteur n est recréé qu au passage actif / inactif

  return { restant, actif: restant > 0, demarrer, arreter };
}
