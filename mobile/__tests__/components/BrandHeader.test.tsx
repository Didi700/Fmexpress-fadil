import { render, screen } from '@testing-library/react-native';

import { BrandHeader } from '@/components/BrandHeader';
import { ConfigError } from '@/components/ConfigError';

describe('BrandHeader', () => {
  it("affiche l'identité de la marque", async () => {
    await render(<BrandHeader />);

    expect(screen.getByText('FM EXPRESS')).toBeTruthy();
    expect(screen.getByText('FRANCE ⟷ BÉNIN')).toBeTruthy();
    expect(screen.getByText('The Bridge of Nations')).toBeTruthy();
  });

  it("utilise l'identité fournie par l'API quand elle est disponible", async () => {
    await render(<BrandHeader identite={{ nom: 'AUTRE', slogan: 'Slogan test', sous_titre: 'A ⟷ B' }} />);

    expect(screen.getByText('AUTRE')).toBeTruthy();
    expect(screen.getByText('Slogan test')).toBeTruthy();
    expect(screen.queryByText('FM EXPRESS')).toBeNull();
  });

  it('le nom est annoncé comme titre pour VoiceOver', async () => {
    await render(<BrandHeader />);

    expect(screen.getByRole('header', { name: 'FM EXPRESS' })).toBeTruthy();
  });
});

describe('ConfigError', () => {
  it('affiche la raison en français et la marche à suivre', async () => {
    await render(<ConfigError raison="La variable EXPO_PUBLIC_API_URL est absente ou vide." />);

    expect(screen.getByText("Configuration de l'application incomplète")).toBeTruthy();
    expect(screen.getByText('La variable EXPO_PUBLIC_API_URL est absente ou vide.')).toBeTruthy();
    expect(screen.getByText(/npm run start:propre/)).toBeTruthy();
  });
});
