/**
 * Enveloppe commune de TOUTES les réponses de l'API /api/v1 : { success, message, data, errors }.
 * Types alignés sur les exemples de `shared/contract/` (voir `contract-check.ts`).
 */

export interface ApiSuccess<T> {
  success: true;
  message: string;
  data: T;
  errors: null;
}

/**
 * Erreurs de validation (HTTP 422) : nom du champ SERVEUR → messages en français.
 *
 * ⚠ Les clés contiennent des POINTS (« articles.0.poids », « articles.0.categorie »). Ce sont des clés
 * littérales, JAMAIS un chemin : ne pas utiliser lodash.get, la notation pointée ni `split('.')` sur
 * ces clés pour y accéder (voir __tests__/shared/contract.test.ts).
 */
export type FieldErrors = Record<string, string[]>;

export interface ApiFailure {
  success: false;
  message: string;
  data: null;
  /** Rempli pour les 422 ; null pour les autres erreurs (401, 403, 404, 429…). */
  errors: FieldErrors | null;
}

export type ApiResponse<T> = ApiSuccess<T> | ApiFailure;

export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}
