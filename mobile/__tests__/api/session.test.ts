import { session } from '@/api';

describe('session (pont avec l\'authentification, étape 3.3)', () => {
  afterEach(() => session.reinitialiser());

  it("par défaut : aucun token et aucune action", async () => {
    expect(await session.obtenirToken()).toBeNull();
    expect(() => session.surNonAuthentifie()).not.toThrow();
  });

  it('délègue au fournisseur de token et au rappel enregistrés, lus à chaque appel', async () => {
    const rappel = jest.fn();
    session.definirFournisseurToken(() => 'T1');
    session.definirSurNonAuthentifie(rappel);

    expect(await session.obtenirToken()).toBe('T1');

    session.definirFournisseurToken(async () => 'T2');
    expect(await session.obtenirToken()).toBe('T2');

    session.surNonAuthentifie();
    expect(rappel).toHaveBeenCalledTimes(1);
  });
});
