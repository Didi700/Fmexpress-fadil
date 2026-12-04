import type { ErreurValidation } from '@/api';

import type { ErreursFormulaire } from './validation';

/**
 * Répartit les erreurs 422 d'un formulaire : chaque message est lu à la CLÉ LITTÉRALE du champ
 * (`premierMessage('email')`, jamais un chemin), puis tout message qui ne correspond à aucun champ du
 * formulaire (clé inattendue, ex. « device_name ») est conservé dans `autres` pour être affiché quand même.
 */
export function repartirErreursServeur(erreur: ErreurValidation, champsDuFormulaire: readonly string[]): { champs: ErreursFormulaire; autres: string[] } {
  const champs: ErreursFormulaire = {};

  for (const cle of champsDuFormulaire) {
    const message = erreur.premierMessage(cle);

    if (message !== undefined) champs[cle] = message;
  }

  const autres = Object.entries(erreur.champs)
    .filter(([cle]) => !champsDuFormulaire.includes(cle))
    .flatMap(([, messages]) => messages);

  return { champs, autres };
}
