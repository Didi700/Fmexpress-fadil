/**
 * Expiration de la session (30 jours côté serveur, voir SANCTUM_TOKEN_EXPIRATION). Le serveur reste l'autorité :
 * la vérification locale évite seulement une requête inutile avec un token qu'on sait périmé.
 */

/** true si la date d'expiration est atteinte. Date absente ou illisible → false (le serveur tranchera par un 401). */
export function estExpiree(expireLe: string | null | undefined, maintenant: number = Date.now()): boolean {
  if (!expireLe) return false;

  const fin = Date.parse(expireLe);

  return !Number.isNaN(fin) && maintenant >= fin;
}
