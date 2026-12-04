import { lireConfiguration } from '@/config/env';

import { creerClientApi, type ClientApi } from './client';
import { ErreurConfiguration } from './errors';
import { session } from './session';

export * from './client';
export * from './errors';
export { session } from './session';

let instance: ClientApi | null = null;

/**
 * Client d'API partagé, créé à la première utilisation à partir de EXPO_PUBLIC_API_URL.
 * Si la configuration est invalide, lève une ErreurConfiguration (aucune requête n'est tentée).
 */
export function clientApi(): ClientApi {
  if (instance) return instance;

  const configuration = lireConfiguration();

  if (!configuration.ok) throw new ErreurConfiguration(configuration.raison);

  instance = creerClientApi({
    baseUrl: configuration.url,
    obtenirToken: () => session.obtenirToken(),
    surNonAuthentifie: () => session.surNonAuthentifie(),
  });

  return instance;
}
