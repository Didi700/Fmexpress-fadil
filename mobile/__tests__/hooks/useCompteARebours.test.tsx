import { act, fireEvent, render, screen } from '@testing-library/react-native';
import { Pressable, Text } from 'react-native';

import { useCompteARebours } from '@/hooks/useCompteARebours';

const horloge = { t: 1_000_000 };

function Sonde() {
  const c = useCompteARebours(() => horloge.t);

  return (
    <>
      <Text testID="restant">{c.restant}</Text>
      <Text testID="actif">{String(c.actif)}</Text>
      <Pressable accessibilityRole="button" onPress={() => c.demarrer(3)}>
        <Text>demarrer</Text>
      </Pressable>
      <Pressable accessibilityRole="button" onPress={() => c.arreter()}>
        <Text>arreter</Text>
      </Pressable>
    </>
  );
}

const lire = (id: string) => screen.getByTestId(id).props.children;

/** Avance l'horloge ET les minuteurs ensemble (comme le temps réel). */
const avancer = (ms: number) =>
  act(async () => {
    horloge.t += ms;
    jest.advanceTimersByTime(ms);
  });

beforeEach(() => {
  jest.useFakeTimers();
  horloge.t = 1_000_000;
});
afterEach(() => jest.useRealTimers());

describe('compte à rebours (Retry-After)', () => {
  it('décompte de 3 à 0 puis devient inactif, et le minuteur est nettoyé', async () => {
    await render(<Sonde />);
    expect(lire('actif')).toBe('false');
    const crees: unknown[] = [];
    const supprimes: unknown[] = [];
    const setOriginal = global.setInterval;
    const clearOriginal = global.clearInterval;
    global.setInterval = ((...args: Parameters<typeof setInterval>) => {
      const id = setOriginal(...args);
      crees.push(id);

      return id;
    }) as typeof setInterval;
    global.clearInterval = ((id: Parameters<typeof clearInterval>[0]) => {
      supprimes.push(id);

      return clearOriginal(id);
    }) as typeof clearInterval;

    await fireEvent.press(screen.getByRole('button', { name: 'demarrer' }));
    expect(lire('restant')).toBe(3);
    expect(lire('actif')).toBe('true');

    await avancer(1000);
    expect(lire('restant')).toBe(2);
    await avancer(1000);
    expect(lire('restant')).toBe(1);
    await avancer(1000);
    expect(lire('restant')).toBe(0);
    expect(lire('actif')).toBe('false');
    global.setInterval = setOriginal;
    global.clearInterval = clearOriginal;

    // Chaque intervalle créé par le hook a été supprimé (aucune fuite).
    expect(crees.length).toBeGreaterThan(0);
    for (const id of crees) expect(supprimes).toContain(id);
  });

  it("reste exact après un passage en arrière-plan : se base sur l'échéance, pas sur le nombre de ticks", async () => {
    await render(<Sonde />);
    await fireEvent.press(screen.getByRole('button', { name: 'demarrer' }));

    // 2,5 s s'écoulent d'un coup (application suspendue) : un seul tick de minuteur.
    await act(async () => {
      horloge.t += 2500;
      jest.advanceTimersByTime(250);
    });

    expect(lire('restant')).toBe(1);
  });

  it('« arreter » remet à zéro immédiatement', async () => {
    await render(<Sonde />);
    await fireEvent.press(screen.getByRole('button', { name: 'demarrer' }));
    await fireEvent.press(screen.getByRole('button', { name: 'arreter' }));

    expect(lire('restant')).toBe(0);
    expect(lire('actif')).toBe('false');
  });
});
