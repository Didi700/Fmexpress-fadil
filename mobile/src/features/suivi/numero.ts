/**
 * Numéro de suivi : « FM » + 8 à 12 chiffres (ex. FM2026110001), comme l'API (/^FM\d{8,12}$/ après
 * strtoupper(trim())). La saisie est SOUPLE : casse et espaces ignorés, y compris au milieu (« fm 2026 1100 01 »).
 * La valeur nettoyée est ce qui est envoyé : l'API, plus stricte sur les espaces intérieurs, l'accepte donc.
 * Validation d'agrément : le serveur reste l'autorité (404 générique pour tout numéro invalide ou inconnu).
 */

export const MOTIF_NUMERO = /^FM\d{8,12}$/;

/** Retire tous les espaces (dont insécables et invisibles) puis met en majuscules. */
export function normaliserNumero(saisie: string): string {
  return saisie.replace(/[\s\u200B-\u200D\uFEFF]+/g, '').toUpperCase();
}

export type ResultatNumero = { ok: true; numero: string } | { ok: false; message: string };

export function validerNumero(saisie: string): ResultatNumero {
  const numero = normaliserNumero(saisie);

  if (numero === '') return { ok: false, message: 'Saisissez un numéro de suivi.' };

  if (!MOTIF_NUMERO.test(numero)) {
    return { ok: false, message: 'Numéro invalide : « FM » suivi de 8 à 12 chiffres (ex. FM2026110001).' };
  }

  return { ok: true, numero };
}
