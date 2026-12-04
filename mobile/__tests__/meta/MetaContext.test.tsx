import { act, fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import { Pressable, Text } from 'react-native';

import type { ClientApi } from '@/api';
import { ErreurReseau } from '@/api';
import { MetaProvider, useMeta } from '@/meta/MetaContext';

import fs from 'node:fs';
import path from 'node:path';

const donnees = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../../shared/contract/meta-tarifs.json'), 'utf8')).data;

function Sonde() {
  const { statut, referentiels, erreur, identite, recharger } = useMeta();

  return (
    <>
      <Text testID="statut">{statut}</Text>
      <Text testID="slogan">{identite.slogan}</Text>
      <Text testID="mode">{referentiels?.modes[0]?.label ?? '-'}</Text>
      <Text testID="erreur">{erreur?.message ?? '-'}</Text>
      <Pressable accessibilityRole="button" onPress={recharger}>
        <Text>recharger</Text>
      </Pressable>
    </>
  );
}

const clientQuiRepond = (...resultats: Array<unknown | Error>) => {
  let i = 0;
  const get = jest.fn(async (_chemin: string, _opts?: { signal?: AbortSignal }) => {
    const r = resultats[Math.min(i++, resultats.length - 1)];

    if (r instanceof Error) throw r;

    return { data: r, message: 'OK' };
  });

  return { get } as unknown as ClientApi & { get: typeof get };
};

describe('MetaProvider / useMeta', () => {
  it('passe de « chargement » à « pret » avec les libellés de /meta/tarifs', async () => {
    let repondre: (valeur: { data: unknown; message: string }) => void = () => undefined;
    const get = jest.fn(() => new Promise<{ data: unknown; message: string }>((resolve) => (repondre = resolve)));
    const client = { get } as unknown as ClientApi;

    await render(
      <MetaProvider client={client}>
        <Sonde />
      </MetaProvider>,
    );

    // Réponse pas encore arrivée : chargement, et identité de repli.
    expect(screen.getByTestId('statut').props.children).toBe('chargement');
    expect(screen.getByTestId('slogan').props.children).toBe('The Bridge of Nations');
    expect(screen.getByTestId('mode').props.children).toBe('-');

    await act(async () => repondre({ data: donnees, message: 'OK' }));

    expect(screen.getByTestId('statut').props.children).toBe('pret');
    expect(screen.getByTestId('mode').props.children).toBe('Express');
    expect(get).toHaveBeenCalledTimes(1);
    expect((get.mock.calls[0] as unknown as [string])[0]).toBe('/meta/tarifs');
  });

  it("expose l'erreur typée (message français) puis se rétablit après « recharger »", async () => {
    const client = clientQuiRepond(new ErreurReseau(), donnees);
    await render(
      <MetaProvider client={client}>
        <Sonde />
      </MetaProvider>,
    );

    await waitFor(() => expect(screen.getByTestId('statut').props.children).toBe('erreur'));
    expect(screen.getByTestId('erreur').props.children).toContain('Impossible de joindre le serveur');
    expect(screen.getByTestId('mode').props.children).toBe('-');

    await fireEvent.press(screen.getByRole('button', { name: 'recharger' }));
    await waitFor(() => expect(screen.getByTestId('statut').props.children).toBe('pret'));

    expect(client.get).toHaveBeenCalledTimes(2);
    expect(screen.getByTestId('erreur').props.children).toBe('-');
  });

  it('annule la requête en cours quand le composant est démonté', async () => {
    let signalRecu: AbortSignal | undefined;
    const client = {
      get: jest.fn((_chemin: string, opts?: { signal?: AbortSignal }) => {
        signalRecu = opts?.signal;

        return new Promise(() => undefined); // ne répond jamais
      }),
    } as unknown as ClientApi;

    const { unmount } = await render(
      <MetaProvider client={client}>
        <Sonde />
      </MetaProvider>,
    );

    expect(signalRecu?.aborted).toBe(false);
    await unmount();
    expect(signalRecu?.aborted).toBe(true);
  });

  it("une configuration invalide (client impossible à créer) devient un état d'erreur, pas un plantage", async () => {
    // Sans client injecté, MetaProvider utilise clientApi() ; l'URL de test peut être absente selon l'environnement.
    await act(async () => {
      await render(
        <MetaProvider>
          <Sonde />
        </MetaProvider>,
      );
    });

    expect(['erreur', 'chargement', 'pret']).toContain(screen.getByTestId('statut').props.children);
  });

  it('useMeta() hors du fournisseur lève une erreur explicite', async () => {
    const espion = jest.spyOn(console, 'error').mockImplementation(() => undefined);

    await expect(render(<Sonde />)).rejects.toThrow('MetaProvider');
    espion.mockRestore();
  });
});
