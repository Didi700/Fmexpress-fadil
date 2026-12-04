import { act, fireEvent, screen, waitFor } from '@testing-library/react-native';

import Connexion from '../../app/(public)/connexion';

import { StockageMemoire, echec, reponseConnexion, reponseDeconnexion, reponseIdentifiantsRefuses } from '../helpers/authTest';
import { auth, monterEcran } from '../helpers/ecrans';

const mockPush = jest.fn();

jest.mock('expo-router', () => ({ useRouter: () => ({ push: mockPush, back: jest.fn() }) }));
jest.mock('@/config/env', () => ({ lireConfiguration: () => ({ ok: true, url: 'http://api.test/api/v1', hote: 'api.test', https: false }) }));

const MOT_DE_PASSE = 'MotDePasseTresSecret#42';

const champ = (id: string) => screen.getByTestId(id);
const remplir = async (email = 'awa@example.com', password = MOT_DE_PASSE) => {
  await fireEvent.changeText(champ('champ-email'), email);
  await fireEvent.changeText(champ('champ-password'), password);
};
const bouton = (nom: string | RegExp) => screen.getByRole('button', { name: nom });
const estDesactive = (b: ReturnType<typeof bouton>) => b.props.accessibilityState?.disabled === true || b.props['aria-disabled'] === true;

beforeEach(() => mockPush.mockClear());

describe('écran de connexion', () => {
  it('affiche les champs, et le mot de passe est MASQUÉ avec un bouton Afficher / Masquer', async () => {
    await monterEcran(<Connexion />, {});

    expect(screen.getByText('Connexion')).toBeTruthy();
    expect(champ('champ-password').props.secureTextEntry).toBe(true);
    expect(champ('champ-email').props.secureTextEntry).toBeFalsy();
    expect(champ('champ-email').props.autoCapitalize).toBe('none');
    expect(champ('champ-password').props.autoCorrect).toBe(false);
    expect(champ('champ-password').props.textContentType).toBe('password');

    await fireEvent.press(bouton('Afficher le mot de passe'));
    expect(champ('champ-password').props.secureTextEntry).toBe(false);
    await fireEvent.press(bouton('Masquer le mot de passe'));
    expect(champ('champ-password').props.secureTextEntry).toBe(true);
  });

  it('champs vides : erreurs sous les champs, AUCUNE requête envoyée', async () => {
    const { serveur } = await monterEcran(<Connexion />, {});

    await fireEvent.press(bouton('Se connecter'));

    expect(screen.getByText("L'adresse e-mail est obligatoire.")).toBeTruthy();
    expect(screen.getByText('Le mot de passe est obligatoire.')).toBeTruthy();
    expect(serveur.appelsVers('POST /auth/login')).toHaveLength(0);
  });

  it("e-mail invalide : message sous le champ e-mail", async () => {
    await monterEcran(<Connexion />, {});
    await remplir('pas-un-email');
    await fireEvent.press(bouton('Se connecter'));

    expect(screen.getByTestId('champ-email-erreur').props.children).toBe("L'adresse e-mail n'est pas valide.");
  });

  it('mauvais mot de passe : message du serveur, e-mail conservé, MOT DE PASSE VIDÉ, toujours déconnecté', async () => {
    await monterEcran(<Connexion />, { 'POST /auth/login': reponseIdentifiantsRefuses() });
    await remplir();
    await fireEvent.press(bouton('Se connecter'));

    await waitFor(() => expect(screen.getByTestId('erreur-generale')).toBeTruthy());
    expect(screen.getByText('Ces identifiants ne correspondent pas à nos enregistrements.')).toBeTruthy();
    expect(champ('champ-email').props.value).toBe('awa@example.com');
    expect(champ('champ-password').props.value).toBe(''); // jamais conservé après l'envoi
    expect(auth.statut).toBe('deconnecte');
  });

  it("erreur 422 du serveur : affichée SOUS le bon champ (clé littérale), le reste en message général", async () => {
    await monterEcran(<Connexion />, {
      'POST /auth/login': echec(422, 'Les données envoyées sont invalides.', {
        email: ["L'adresse e-mail n'est pas valide."],
        device_name: ["Le champ nom de l'appareil ne doit pas dépasser 100 caractères."],
      }),
    });
    await remplir();
    await fireEvent.press(bouton('Se connecter'));

    await waitFor(() => expect(screen.getByTestId('champ-email-erreur')).toBeTruthy());
    expect(screen.getByTestId('champ-email-erreur').props.children).toBe("L'adresse e-mail n'est pas valide.");
    expect(screen.getByTestId('erreur-generale')).toBeTruthy();
    expect(screen.getByText(/nom de l'appareil/)).toBeTruthy();
    expect(screen.queryByTestId('champ-password-erreur')).toBeNull();
  });

  it('erreur réseau : message français, rien de technique', async () => {
    await monterEcran(<Connexion />, { 'POST /auth/login': new TypeError('Network request failed http://api.test') });
    await remplir();
    await fireEvent.press(bouton('Se connecter'));

    await waitFor(() => expect(screen.getByTestId('erreur-generale')).toBeTruthy());
    expect(screen.getByText(/Impossible de joindre le serveur/)).toBeTruthy();
    expect(JSON.stringify(screen.toJSON())).not.toContain('api.test');
  });

  it('compte ADMIN : message « réservé aux clients », toujours déconnecté, token révoqué', async () => {
    const { serveur } = await monterEcran(<Connexion />, { 'POST /auth/login': reponseConnexion('ADMIN'), 'POST /auth/logout': reponseDeconnexion() });
    await remplir('admin@example.com');
    await fireEvent.press(bouton('Se connecter'));

    await waitFor(() => expect(screen.getByTestId('erreur-generale')).toBeTruthy());
    expect(screen.getByText(/réservée aux clients/)).toBeTruthy();
    expect(auth.statut).toBe('deconnecte');
    expect(serveur.appelsVers('POST /auth/logout')).toHaveLength(1);
    expect(champ('champ-password').props.value).toBe('');
  });

  it('succès : la session est ouverte', async () => {
    await monterEcran(<Connexion />, { 'POST /auth/login': reponseConnexion() });
    await remplir();
    await fireEvent.press(bouton('Se connecter'));

    await waitFor(() => expect(auth.statut).toBe('connecte'));
  });

  it('empêche le double envoi pendant la requête', async () => {
    let finir: () => void = () => undefined;
    const { serveur } = await monterEcran(<Connexion />, {
      'POST /auth/login': () => {
        throw new Error('non utilisé');
      },
    });
    (serveur.fetchImpl as unknown as jest.Mock).mockImplementation((url: string) =>
      url.endsWith('/auth/login') ? new Promise<Response>((r) => (finir = () => r(reponseIdentifiantsRefuses()))) : Promise.reject(new Error('inattendu')),
    );

    await remplir();
    await fireEvent.press(bouton('Se connecter'));
    await fireEvent.press(bouton('Se connecter'));
    await fireEvent.press(bouton('Se connecter'));

    expect(
      (serveur.fetchImpl as unknown as jest.Mock).mock.calls.filter(([u]: [string]) => u.endsWith('/auth/login')),
    ).toHaveLength(1);

    await act(async () => finir());
  });

  it('« Créer un compte » ouvre l\'inscription', async () => {
    await monterEcran(<Connexion />, {});
    await fireEvent.press(bouton('Créer un compte'));

    expect(mockPush).toHaveBeenCalledWith('/inscription');
  });

  it('« Suivre un colis sans compte » ouvre le suivi public', async () => {
    await monterEcran(<Connexion />, {});
    await fireEvent.press(bouton('Suivre un colis sans compte'));

    expect(mockPush).toHaveBeenCalledWith('/suivi');
  });

  it('affiche le motif de retour à la connexion (session expirée détectée au démarrage)', async () => {
    const stockage = new StockageMemoire({ token: '7|ancien', expireLe: '2026-12-01T00:00:00+00:00' });
    await monterEcran(<Connexion />, {}, stockage);

    await waitFor(() => expect(screen.getByTestId('motif-deconnexion')).toBeTruthy());
    expect(screen.getByText('Votre session a expiré. Veuillez vous reconnecter.')).toBeTruthy();
  });
});

describe('429 : compte à rebours avec Retry-After', () => {
  beforeEach(() => jest.useFakeTimers());
  afterEach(() => jest.useRealTimers());

  const limite = () => echec(429, 'Trop de tentatives de connexion. Réessayez dans 38 secondes.', null, { 'Retry-After': '38' });

  it('affiche le décompte, désactive le bouton pendant l\'attente, puis le réactive', async () => {
    const { serveur } = await monterEcran(<Connexion />, { 'POST /auth/login': limite() });
    await remplir();
    await fireEvent.press(bouton('Se connecter'));
    await act(async () => undefined);

    expect(screen.getByTestId('compte-a-rebours')).toBeTruthy();
    expect(screen.getByText(/patienter 38 s/)).toBeTruthy();

    const attente = bouton('Réessayer dans 38 s');
    expect(estDesactive(attente)).toBe(true);

    // Appuyer pendant l'attente n'envoie rien.
    await fireEvent.press(attente);
    expect(serveur.appelsVers('POST /auth/login')).toHaveLength(1);

    await act(async () => {
      jest.advanceTimersByTime(10_000);
    });
    expect(screen.getByText(/patienter 28 s/)).toBeTruthy();

    await act(async () => {
      jest.advanceTimersByTime(28_500);
    });

    expect(screen.queryByTestId('compte-a-rebours')).toBeNull();
    expect(estDesactive(bouton('Se connecter'))).toBe(false);
  });

  it("le mot de passe est vidé aussi après un 429", async () => {
    await monterEcran(<Connexion />, { 'POST /auth/login': limite() });
    await remplir();
    await fireEvent.press(bouton('Se connecter'));
    await act(async () => undefined);

    expect(champ('champ-password').props.value).toBe('');
  });

  it("sans en-tête Retry-After : le message du serveur est affiché, sans décompte inventé", async () => {
    await monterEcran(<Connexion />, { 'POST /auth/login': echec(429, 'Trop de requêtes, réessayez dans un instant.') });
    await remplir();
    await fireEvent.press(bouton('Se connecter'));
    await act(async () => undefined);

    expect(screen.queryByTestId('compte-a-rebours')).toBeNull();
    expect(screen.getByText('Trop de requêtes, réessayez dans un instant.')).toBeTruthy();
  });
});
