import * as SecureStore from 'expo-secure-store';

import { CLES, stockageSecurise } from '@/auth/stockage';

jest.mock('expo-secure-store', () => ({
  WHEN_UNLOCKED_THIS_DEVICE_ONLY: 'WHEN_UNLOCKED_THIS_DEVICE_ONLY',
  getItemAsync: jest.fn(),
  setItemAsync: jest.fn(),
  deleteItemAsync: jest.fn(),
}));

const sec = SecureStore as unknown as Record<'getItemAsync' | 'setItemAsync' | 'deleteItemAsync', jest.Mock>;
const OPTIONS = { keychainAccessible: 'WHEN_UNLOCKED_THIS_DEVICE_ONLY' };

beforeEach(() => jest.resetAllMocks());

describe('stockage de la session dans le Keychain (expo-secure-store)', () => {
  it('les clés ne contiennent que des caractères autorisés par SecureStore', () => {
    for (const cle of Object.values(CLES)) expect(cle).toMatch(/^[A-Za-z0-9._-]+$/);
  });

  it("écrit le token et l'échéance avec le niveau de protection « appareil déverrouillé, cet appareil seulement »", async () => {
    await stockageSecurise.ecrire({ token: '7|abc', expireLe: '2027-01-01T00:00:00+00:00' });

    expect(sec.setItemAsync).toHaveBeenCalledWith(CLES.token, '7|abc', OPTIONS);
    expect(sec.setItemAsync).toHaveBeenCalledWith(CLES.expiration, '2027-01-01T00:00:00+00:00', OPTIONS);
  });

  it("une session sans échéance s'écrit avec une valeur vide et se relit avec expireLe: null", async () => {
    await stockageSecurise.ecrire({ token: '7|abc', expireLe: null });
    expect(sec.setItemAsync).toHaveBeenCalledWith(CLES.expiration, '', OPTIONS);

    sec.getItemAsync.mockImplementation(async (cle: string) => (cle === CLES.token ? '7|abc' : ''));
    await expect(stockageSecurise.lire()).resolves.toEqual({ token: '7|abc', expireLe: null });
  });

  it('relit la session ; sans token, aucune session', async () => {
    sec.getItemAsync.mockImplementation(async (cle: string) => (cle === CLES.token ? '7|abc' : '2027-01-01T00:00:00+00:00'));
    await expect(stockageSecurise.lire()).resolves.toEqual({ token: '7|abc', expireLe: '2027-01-01T00:00:00+00:00' });

    sec.getItemAsync.mockResolvedValue(null);
    await expect(stockageSecurise.lire()).resolves.toBeNull();
  });

  it("Keychain illisible → aucune session (jamais d'exception vers l'interface)", async () => {
    sec.getItemAsync.mockRejectedValue(new Error('Keychain verrouillé'));

    await expect(stockageSecurise.lire()).resolves.toBeNull();
    await expect(stockageSecurise.lireIdInstallation()).resolves.toBeNull();
  });

  it("effacer supprime le token ET l'échéance, même si la première suppression échoue", async () => {
    sec.deleteItemAsync.mockRejectedValueOnce(new Error('échec')).mockResolvedValueOnce(undefined);

    await expect(stockageSecurise.effacer()).resolves.toBeUndefined();
    expect(sec.deleteItemAsync).toHaveBeenCalledWith(CLES.token, OPTIONS);
    expect(sec.deleteItemAsync).toHaveBeenCalledWith(CLES.expiration, OPTIONS);
  });

  it("l'erreur d'écriture est propagée (la connexion révoque alors le token)", async () => {
    sec.setItemAsync.mockRejectedValue(new Error('Keychain plein'));

    await expect(stockageSecurise.ecrire({ token: 't', expireLe: null })).rejects.toThrow();
  });
});
