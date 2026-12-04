import { Platform } from 'react-native';

import { genererIdCourt, LONGUEUR_ID, MOTIF_DEVICE_NAME, nomAppareil } from '@/auth/appareil';

import { StockageMemoire } from '../helpers/authTest';

describe('identifiant et nom d\'appareil', () => {
  it('identifiant : 8 caractères alphanumériques minuscules', () => {
    for (let i = 0; i < 50; i++) expect(genererIdCourt()).toMatch(/^[a-z0-9]{8}$/);

    expect(LONGUEUR_ID).toBe(8);
  });

  it('est réellement aléatoire (pas de répétition sur 200 tirages)', () => {
    expect(new Set(Array.from({ length: 200 }, () => genererIdCourt())).size).toBe(200);
  });

  it('se construit à partir des octets aléatoires fournis (déterministe en test)', () => {
    expect(genererIdCourt(() => [0, 1, 2, 3, 4, 5, 6, 7])).toBe('abcdefgh');
    expect(genererIdCourt(() => [36, 37, 38, 39, 40, 41, 42, 43])).toBe('abcdefgh'); // modulo l'alphabet
  });

  it('nom d\'appareil = « ios- » + identifiant, sur iPhone', async () => {
    expect(Platform.OS).toBe('ios');
    expect(await nomAppareil(new StockageMemoire(), () => 'k3j9x0aq')).toBe('ios-k3j9x0aq');
  });

  it('respecte le format attendu par le serveur et par la déduction de plateforme du journal', async () => {
    const nom = await nomAppareil(new StockageMemoire());

    expect(nom).toMatch(MOTIF_DEVICE_NAME);
    expect(nom.length).toBeLessThanOrEqual(100); // device_name : 100 caractères maximum
    expect(nom.toLowerCase()).toContain('ios'); // « ios » → plateforme iOS dans le journal d'activité
  });

  it('est conservé : le même identifiant est réutilisé aux connexions suivantes', async () => {
    const stockage = new StockageMemoire();
    const generer = jest.fn().mockReturnValueOnce('aaaa1111').mockReturnValueOnce('bbbb2222');

    expect(await nomAppareil(stockage, generer)).toBe('ios-aaaa1111');
    expect(await nomAppareil(stockage, generer)).toBe('ios-aaaa1111');
    expect(generer).toHaveBeenCalledTimes(1);
  });

  it('un identifiant stocké invalide est remplacé (jamais renvoyé tel quel)', async () => {
    const stockage = new StockageMemoire();
    stockage.idInstallation = 'Mon iPhone de Fadil <script>';

    const nom = await nomAppareil(stockage, () => 'zzzz9999');

    expect(nom).toBe('ios-zzzz9999');
    expect(nom).not.toContain('Fadil');
  });

  it("ne contient AUCUNE donnée personnelle : seul l'identifiant aléatoire est stocké", async () => {
    const stockage = new StockageMemoire();
    const nom = await nomAppareil(stockage);

    expect(stockage.historique).toEqual([nom.replace('ios-', '')]);
  });

  it("un Keychain qui refuse l'écriture n'empêche pas de se connecter", async () => {
    const stockage = new StockageMemoire();
    stockage.ecrireIdInstallation = async () => {
      throw new Error('Keychain indisponible');
    };

    await expect(nomAppareil(stockage, () => 'abcd1234')).resolves.toBe('ios-abcd1234');
  });
});
