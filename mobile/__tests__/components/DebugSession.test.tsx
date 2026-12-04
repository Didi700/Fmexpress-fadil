import { fireEvent, render, screen, waitFor } from '@testing-library/react-native';

import type { ClientApi } from '@/api';
import { ErreurReseau } from '@/api';
import { DebugSession } from '@/components/DebugSession';

const bouton = () => screen.getByRole('button', { name: 'Tester une requête authentifiée' });

describe('DebugSession (temporaire)', () => {
  it('requête acceptée : le dit', async () => {
    const get = jest.fn(async () => ({ data: {}, message: 'OK' }));
    await render(<DebugSession client={{ get } as unknown as ClientApi} />);
    await fireEvent.press(bouton());

    await waitFor(() => expect(screen.getByTestId('debug-session-resultat')).toBeTruthy());
    expect(screen.getByText(/Requête authentifiée acceptée/)).toBeTruthy();
    expect(get).toHaveBeenCalledWith('/dashboard');
  });

  it('échec : message français et type', async () => {
    const get = jest.fn(async () => {
      throw new ErreurReseau();
    });
    await render(<DebugSession client={{ get } as unknown as ClientApi} />);
    await fireEvent.press(bouton());

    await waitFor(() => expect(screen.getByText(/Échec \(reseau\)/)).toBeTruthy());
  });
});
