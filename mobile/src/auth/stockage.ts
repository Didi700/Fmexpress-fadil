import * as SecureStore from 'expo-secure-store';

/**
 * Stockage de la session dans le Keychain iOS (expo-secure-store) — JAMAIS AsyncStorage.
 *  - `WHEN_UNLOCKED_THIS_DEVICE_ONLY` : lisible seulement appareil déverrouillé, non migré vers un autre appareil.
 *  - Attention : le Keychain iOS peut CONSERVER ces valeurs après désinstallation de l'application. Un token
 *    retrouvé au démarrage n'est donc jamais cru sur parole : il est validé par GET /auth/me.
 */

export interface SessionStockee {
  token: string;
  /** Date d'expiration ISO 8601, ou null si le serveur n'en a pas fixé. */
  expireLe: string | null;
}

export interface StockageSession {
  lire(): Promise<SessionStockee | null>;
  ecrire(session: SessionStockee): Promise<void>;
  effacer(): Promise<void>;
  lireIdInstallation(): Promise<string | null>;
  ecrireIdInstallation(id: string): Promise<void>;
}

// Clés : caractères autorisés par SecureStore = alphanumériques, « . », « - », « _ ».
export const CLES = {
  token: 'fm.session.token',
  expiration: 'fm.session.expiration',
  installation: 'fm.installation.id',
} as const;

const OPTIONS: SecureStore.SecureStoreOptions = { keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY };

export const stockageSecurise: StockageSession = {
  async lire() {
    try {
      const token = await SecureStore.getItemAsync(CLES.token, OPTIONS);

      if (!token) return null;

      const expiration = await SecureStore.getItemAsync(CLES.expiration, OPTIONS);

      return { token, expireLe: expiration ? expiration : null };
    } catch {
      // Keychain illisible : on se comporte comme s'il n'y avait pas de session.
      return null;
    }
  },

  async ecrire({ token, expireLe }) {
    await SecureStore.setItemAsync(CLES.token, token, OPTIONS);
    await SecureStore.setItemAsync(CLES.expiration, expireLe ?? '', OPTIONS);
  },

  async effacer() {
    // Les deux suppressions sont tentées même si la première échoue.
    await Promise.allSettled([SecureStore.deleteItemAsync(CLES.token, OPTIONS), SecureStore.deleteItemAsync(CLES.expiration, OPTIONS)]);
  },

  async lireIdInstallation() {
    try {
      return (await SecureStore.getItemAsync(CLES.installation, OPTIONS)) || null;
    } catch {
      return null;
    }
  },

  async ecrireIdInstallation(id) {
    await SecureStore.setItemAsync(CLES.installation, id, OPTIONS);
  },
};
