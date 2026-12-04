import { fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import fs from 'node:fs';
import path from 'node:path';

import type { ClientApi } from '@/api';
import { ErreurIntrouvable, ErreurLimite, ErreurReseau } from '@/api';
import { DebugApi } from '@/components/DebugApi';
import { MetaProvider } from '@/meta/MetaContext';

const tarifs = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../../shared/contract/meta-tarifs.json'), 'utf8')).data;

type Comportement = { meta?: () => unknown; suivi?: (n: number) => never | void };

/** Faux client : /meta/tarifs → `meta`, /suivi/... → `suivi` (appelé avec le numéro d'appel, 1, 2, 3…). */
function faux({ meta, suivi }: Comportement) {
  let appelsSuivi = 0;
  const get = jest.fn(async (chemin: string) => {
    if (chemin === '/meta/tarifs') return { data: await meta?.(), message: 'OK' };

    appelsSuivi++;
    suivi?.(appelsSuivi);

    return { data: {}, message: 'OK' };
  });

  return Object.assign({ get } as unknown as ClientApi, { appelsSuivi: () => appelsSuivi });
}

const monter = (client: ClientApi) =>
  render(
    <MetaProvider client={client}>
      <DebugApi client={client} />
    </MetaProvider>,
  );

describe('DebugApi (indicateur temporaire)', () => {
  it('affiche les libellés reçus de /meta/tarifs : la connexion iPhone → Mac fonctionne', async () => {
    await monter(faux({ meta: () => tarifs }));
    await waitFor(() => expect(screen.getByTestId('debug-libelles')).toBeTruthy());

    expect(screen.getByText("✓ Connexion à l'API réussie")).toBeTruthy();
    expect(screen.getByText('9 catégories · 2 modes · 9 statuts')).toBeTruthy();
    expect(screen.getByText(/Express \(7-10 jours ouvrés\) · Urgente \(3-5 jours ouvrés\)/)).toBeTruthy();
    expect(screen.getByText(/Téléphone portable, Montre connectée/)).toBeTruthy();
    expect(screen.getByText(/En attente de confirmation, Confirmée/)).toBeTruthy();
  });

  it("n'affiche aucun tarif", async () => {
    await monter(faux({ meta: () => tarifs }));
    await waitFor(() => expect(screen.getByTestId('debug-libelles')).toBeTruthy());

    const texte = JSON.stringify(screen.toJSON());

    expect(texte).not.toMatch(/€|prix|multiplicateur|0\.02|1\.5/);
  });

  it('erreur réseau (mode avion) : message français + type, puis « Réessayer »', async () => {
    let appels = 0;
    await monter(
      faux({
        meta: () => {
          if (appels++ === 0) throw new ErreurReseau();

          return tarifs;
        },
      }),
    );

    await waitFor(() => expect(screen.getByTestId('debug-erreur')).toBeTruthy());
    expect(screen.getByText(/Impossible de joindre le serveur/)).toBeTruthy();
    expect(screen.getByText('Type : reseau')).toBeTruthy();

    await fireEvent.press(screen.getByRole('button', { name: 'Réessayer' }));
    await waitFor(() => expect(screen.getByTestId('debug-libelles')).toBeTruthy());
  });

  it('test de limite : affiche le 429, le rang de la requête, Retry-After et le compte à rebours', async () => {
    const client = faux({
      meta: () => tarifs,
      suivi: (n) => {
        throw n < 4 ? new ErreurIntrouvable() : new ErreurLimite(42, 'Trop de requêtes, réessayez dans un instant.');
      },
    });
    await monter(client);
    await waitFor(() => expect(screen.getByTestId('debug-libelles')).toBeTruthy());

    await fireEvent.press(screen.getByRole('button', { name: 'Tester la limite (429)' }));
    await waitFor(() => expect(screen.getByTestId('debug-429')).toBeTruthy());

    expect(screen.getByText('429 reçu à la requête n°4')).toBeTruthy();
    expect(screen.getByText(/Retry-After : 42 s · réessayez dans 42 s/)).toBeTruthy();
    expect(client.appelsSuivi()).toBe(4); // s'arrête au premier 429
  });

  it('Retry-After absent : le dit clairement, sans inventer de valeur', async () => {
    const client = faux({
      meta: () => tarifs,
      suivi: () => {
        throw new ErreurLimite(null);
      },
    });
    await monter(client);
    await waitFor(() => expect(screen.getByTestId('debug-libelles')).toBeTruthy());

    await fireEvent.press(screen.getByRole('button', { name: 'Tester la limite (429)' }));
    await waitFor(() => expect(screen.getByTestId('debug-429')).toBeTruthy());

    expect(screen.getByText(/Retry-After : absent/)).toBeTruthy();
  });

  it('aucun 429 après 21 requêtes : le signale', async () => {
    const client = faux({
      meta: () => tarifs,
      suivi: () => {
        throw new ErreurIntrouvable();
      },
    });
    await monter(client);
    await waitFor(() => expect(screen.getByTestId('debug-libelles')).toBeTruthy());

    await fireEvent.press(screen.getByRole('button', { name: 'Tester la limite (429)' }));
    await waitFor(() => expect(screen.getByText(/Aucun 429 après 21 requêtes/)).toBeTruthy());

    expect(client.appelsSuivi()).toBe(21);
  });

  it('autre échec pendant le test (réseau coupé) : message français', async () => {
    const client = faux({
      meta: () => tarifs,
      suivi: () => {
        throw new ErreurReseau();
      },
    });
    await monter(client);
    await waitFor(() => expect(screen.getByTestId('debug-libelles')).toBeTruthy());

    await fireEvent.press(screen.getByRole('button', { name: 'Tester la limite (429)' }));
    await waitFor(() => expect(screen.getByText(/Échec \(reseau\)/)).toBeTruthy());
  });
});
