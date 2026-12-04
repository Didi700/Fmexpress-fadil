import { act, fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import { Pressable, Text } from 'react-native';

import { ErreurAnnulee, ErreurReseau, MESSAGES } from '@/api';
import { useRequete } from '@/hooks/useRequete';

type Executer = (signal: AbortSignal, cle: string) => Promise<string>;

function Sonde({ executer, cle }: { executer: Executer; cle: string }) {
  const r = useRequete((signal) => executer(signal, cle), [cle]);

  return (
    <>
      <Text testID="statut">{r.statut}</Text>
      <Text testID="donnees">{r.donnees ?? '-'}</Text>
      <Text testID="erreur">{r.erreur?.message ?? '-'}</Text>
      <Pressable accessibilityRole="button" onPress={r.recharger}>
        <Text>recharger</Text>
      </Pressable>
    </>
  );
}

const lire = (id: string) => screen.getByTestId(id).props.children;

describe('useRequete', () => {
  it('chargement → pret', async () => {
    let repondre: (v: string) => void = () => undefined;
    await render(<Sonde executer={() => new Promise<string>((r) => (repondre = r))} cle="a" />);

    expect(lire('statut')).toBe('chargement');
    await act(async () => repondre('résultat'));

    expect(lire('statut')).toBe('pret');
    expect(lire('donnees')).toBe('résultat');
  });

  it("chargement → erreur typée (message français), puis « recharger » relance la requête", async () => {
    const executer = jest.fn<Promise<string>, [AbortSignal, string]>().mockRejectedValueOnce(new ErreurReseau()).mockResolvedValueOnce('ok');
    await render(<Sonde executer={executer} cle="a" />);

    await waitFor(() => expect(lire('statut')).toBe('erreur'));
    expect(lire('erreur')).toBe(MESSAGES.reseau);

    await fireEvent.press(screen.getByRole('button', { name: 'recharger' }));
    await waitFor(() => expect(lire('statut')).toBe('pret'));

    expect(executer).toHaveBeenCalledTimes(2);
  });

  it("un résultat PÉRIMÉ n'écrase pas le plus récent (changement de paramètre pendant une requête lente)", async () => {
    const resolveurs: Record<string, (v: string) => void> = {};
    const executer: Executer = (_signal, cle) => new Promise((r) => (resolveurs[cle] = r));

    const { rerender } = await render(<Sonde executer={executer} cle="lent" />);
    await rerender(<Sonde executer={executer} cle="rapide" />);

    await act(async () => resolveurs.rapide?.('réponse rapide'));
    await act(async () => resolveurs.lent?.('réponse LENTE périmée'));

    expect(lire('donnees')).toBe('réponse rapide');
  });

  it('la requête précédente est annulée quand une nouvelle démarre, et au démontage', async () => {
    const signaux: Record<string, AbortSignal> = {};
    const executer: Executer = (signal, cle) => {
      signaux[cle] = signal;

      return new Promise(() => undefined);
    };

    const { rerender, unmount } = await render(<Sonde executer={executer} cle="a" />);
    expect(signaux.a?.aborted).toBe(false);

    await rerender(<Sonde executer={executer} cle="b" />);
    expect(signaux.a?.aborted).toBe(true);
    expect(signaux.b?.aborted).toBe(false);

    await unmount();
    expect(signaux.b?.aborted).toBe(true);
  });

  it("une annulation n'est PAS une erreur : rien n'est affiché", async () => {
    await render(<Sonde executer={() => Promise.reject(new ErreurAnnulee())} cle="a" />);
    await act(async () => undefined);

    expect(lire('statut')).toBe('chargement');
    expect(lire('erreur')).toBe('-');
  });

  it("une exception inconnue (ou synchrone) devient une erreur générique : son texte n'est jamais affiché", async () => {
    await render(
      <Sonde
        executer={() => {
          throw new Error('détail technique : mot de passe de la base = secret');
        }}
        cle="a"
      />,
    );
    await waitFor(() => expect(lire('statut')).toBe('erreur'));

    expect(lire('erreur')).toBe(MESSAGES.inconnue);
    expect(lire('erreur')).not.toContain('secret');
  });
});
