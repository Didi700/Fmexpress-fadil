import { render, screen } from '@testing-library/react-native';

import type { EtapeSuivi } from '@shared/envoi';

import { BadgeStatut } from '@/components/BadgeStatut';
import { FilSuivi } from '@/components/FilSuivi';
import { fixture } from '../helpers/authTest';

const timeline: EtapeSuivi[] = fixture('envoi-detail').data.timeline;

const etapes = (actuel: number): EtapeSuivi[] => timeline.map((e, i) => ({ ...e, atteint: i <= actuel, actuel: i === actuel }));

describe('BadgeStatut', () => {
  it('affiche le libellé de l\'API (pas le code) et le dit à VoiceOver', async () => {
    await render(<BadgeStatut code="EN_TRANSIT" libelle="En transit" />);

    expect(screen.getByText('En transit')).toBeTruthy();
    expect(screen.queryByText('EN_TRANSIT')).toBeNull();
    expect(screen.getByLabelText('Statut : En transit')).toBeTruthy();
  });

  it('un statut inconnu s\'affiche quand même (libellé du serveur)', async () => {
    await render(<BadgeStatut code="NOUVEAU_STATUT" libelle="Nouveau statut" />);

    expect(screen.getByText('Nouveau statut')).toBeTruthy();
  });
});

describe('FilSuivi (chronologie)', () => {
  it('affiche toutes les étapes avec les libellés de l\'API', async () => {
    await render(<FilSuivi etapes={etapes(0)} />);

    for (const e of timeline) expect(screen.getByText(e.label)).toBeTruthy();
  });

  it("dit l'état de chaque étape en toutes lettres (franchie / en cours / à venir), pas seulement par la couleur", async () => {
    await render(<FilSuivi etapes={etapes(2)} />);

    expect(screen.getByLabelText('En attente de confirmation : franchie')).toBeTruthy();
    expect(screen.getByLabelText('Confirmée : franchie')).toBeTruthy();
    expect(screen.getByLabelText('Récupéré : en cours')).toBeTruthy();
    expect(screen.getByLabelText('En préparation : à venir')).toBeTruthy();
    expect(screen.getByLabelText('Livré : à venir')).toBeTruthy();
    expect(screen.getByText('Étape en cours')).toBeTruthy();
  });

  it('envoi livré : toutes les étapes franchies, la dernière « en cours »', async () => {
    await render(<FilSuivi etapes={etapes(7)} />);

    expect(screen.getByLabelText('Livré : en cours')).toBeTruthy();
    expect(screen.getByLabelText('Arrivé au Bénin : franchie')).toBeTruthy();
  });

  it('envoi annulé : étape « Annulée » mise en évidence, aucune étape franchie avant', async () => {
    const annule: EtapeSuivi[] = [
      ...timeline.map((e) => ({ ...e, atteint: false, actuel: false })),
      { statut: 'ANNULEE', label: 'Annulée', atteint: true, actuel: true },
    ];
    await render(<FilSuivi etapes={annule} />);

    expect(screen.getByLabelText('Annulée : annulée')).toBeTruthy();
    expect(screen.getByText('Envoi annulé')).toBeTruthy();
    expect(screen.getByLabelText('Confirmée : à venir')).toBeTruthy();
    expect(screen.queryByText('Étape en cours')).toBeNull();
  });

  it('liste vide : ne plante pas', async () => {
    await render(<FilSuivi etapes={[]} />);

    expect(screen.getByTestId('fil-suivi')).toBeTruthy();
  });
});
