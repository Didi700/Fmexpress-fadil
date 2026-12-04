import { act, fireEvent, screen, waitFor } from '@testing-library/react-native';

import Inscription from '../../app/(public)/inscription';

import { echec, reponseConnexion } from '../helpers/authTest';
import { auth, monterEcran } from '../helpers/ecrans';

const mockBack = jest.fn();

jest.mock('expo-router', () => ({ useRouter: () => ({ push: jest.fn(), back: mockBack }) }));
jest.mock('@/config/env', () => ({ lireConfiguration: () => ({ ok: true, url: 'http://api.test/api/v1', hote: 'api.test', https: false }) }));

const MOT_DE_PASSE = 'MotDePasseTresSecret#42';
const champ = (id: string) => screen.getByTestId(id);
const bouton = (nom: string | RegExp) => screen.getByRole('button', { name: nom });
const estDesactive = (b: ReturnType<typeof bouton>) => b.props.accessibilityState?.disabled === true;

async function remplir(surcharge: Record<string, string> = {}) {
  const valeurs = {
    'champ-prenom': 'Awa',
    'champ-nom': 'Dossou',
    'champ-email': 'awa@example.com',
    'champ-telephone': '0600000000',
    'champ-password': MOT_DE_PASSE,
    'champ-confirmation': MOT_DE_PASSE,
    ...surcharge,
  };

  for (const [id, valeur] of Object.entries(valeurs)) await fireEvent.changeText(champ(id), valeur);
}

describe("écran d'inscription", () => {
  it('les deux champs de mot de passe sont masqués, le clavier ne corrige ni ne suggère rien dessus', async () => {
    await monterEcran(<Inscription />, {});

    for (const id of ['champ-password', 'champ-confirmation']) {
      expect(champ(id).props.secureTextEntry).toBe(true);
      expect(champ(id).props.autoCorrect).toBe(false);
      expect(champ(id).props.textContentType).toBe('newPassword');
    }
  });

  it('formulaire vide : toutes les erreurs obligatoires sous leurs champs, aucune requête', async () => {
    const { serveur } = await monterEcran(<Inscription />, {});

    await fireEvent.press(bouton('Créer mon compte'));

    expect(champ('champ-prenom-erreur').props.children).toBe('Le prénom est obligatoire.');
    expect(champ('champ-nom-erreur').props.children).toBe('Le nom est obligatoire.');
    expect(champ('champ-email-erreur').props.children).toBe("L'adresse e-mail est obligatoire.");
    expect(champ('champ-password-erreur').props.children).toBe('Le mot de passe est obligatoire.');
    expect(serveur.appelsVers('POST /auth/register')).toHaveLength(0);
  });

  it('mot de passe trop court et confirmation différente : messages sous les bons champs', async () => {
    const { serveur } = await monterEcran(<Inscription />, {});

    await remplir({ 'champ-password': '1234567', 'champ-confirmation': '1234567' });
    await fireEvent.press(bouton('Créer mon compte'));
    expect(champ('champ-password-erreur').props.children).toBe('Le mot de passe doit contenir au moins 8 caractères.');

    await remplir({ 'champ-password': '12345678', 'champ-confirmation': 'autre-chose' });
    await fireEvent.press(bouton('Créer mon compte'));
    expect(champ('champ-confirmation-erreur').props.children).toBe('La confirmation du mot de passe ne correspond pas.');
    expect(serveur.appelsVers('POST /auth/register')).toHaveLength(0);
  });

  it('succès : compte créé, session ouverte', async () => {
    const { serveur } = await monterEcran(<Inscription />, { 'POST /auth/register': reponseConnexion() });
    await remplir();
    await fireEvent.press(bouton('Créer mon compte'));

    await waitFor(() => expect(auth.statut).toBe('connecte'));
    expect(serveur.appelsVers('POST /auth/register')[0]?.corps).toMatchObject({ prenom: 'Awa', email: 'awa@example.com', password_confirmation: MOT_DE_PASSE });
  });

  it('erreurs 422 du serveur : chacune SOUS son champ (clés lues telles quelles), les inconnues en message général', async () => {
    await monterEcran(<Inscription />, {
      'POST /auth/register': echec(422, 'Les données envoyées sont invalides.', {
        email: ['Cette adresse e-mail est déjà utilisée.'],
        password: ['La confirmation du champ mot de passe ne correspond pas.'],
        telephone: ['Le téléphone ne doit pas dépasser 20 caractères.'],
        'articles.0.poids': ['Clé à points inattendue.'],
      }),
    });
    await remplir();
    await fireEvent.press(bouton('Créer mon compte'));

    await waitFor(() => expect(champ('champ-email-erreur')).toBeTruthy());
    expect(champ('champ-email-erreur').props.children).toBe('Cette adresse e-mail est déjà utilisée.');
    expect(champ('champ-password-erreur').props.children).toBe('La confirmation du champ mot de passe ne correspond pas.');
    expect(champ('champ-telephone-erreur').props.children).toBe('Le téléphone ne doit pas dépasser 20 caractères.');
    expect(screen.getByText('Clé à points inattendue.')).toBeTruthy(); // rien n'est perdu
    expect(auth.statut).toBe('deconnecte');
  });

  it('les mots de passe sont vidés après l\'envoi (réussi ou non), les autres champs conservés', async () => {
    await monterEcran(<Inscription />, { 'POST /auth/register': echec(500, 'Exception') });
    await remplir();
    await fireEvent.press(bouton('Créer mon compte'));

    await waitFor(() => expect(screen.getByTestId('erreur-generale')).toBeTruthy());
    expect(champ('champ-password').props.value).toBe('');
    expect(champ('champ-confirmation').props.value).toBe('');
    expect(champ('champ-email').props.value).toBe('awa@example.com');
    expect(screen.getByText(/Le serveur rencontre un problème/)).toBeTruthy(); // jamais le texte brut du serveur
    expect(JSON.stringify(screen.toJSON())).not.toContain('Exception');
  });

  it('« J\'ai déjà un compte » revient à la connexion', async () => {
    await monterEcran(<Inscription />, {});
    await fireEvent.press(bouton("J'ai déjà un compte"));

    expect(mockBack).toHaveBeenCalled();
  });

  describe('429 : compte à rebours', () => {
    beforeEach(() => jest.useFakeTimers());
    afterEach(() => jest.useRealTimers());

    it('décompte affiché, bouton désactivé pendant l\'attente puis réactivé', async () => {
      const { serveur } = await monterEcran(<Inscription />, {
        'POST /auth/register': echec(429, 'Trop de requêtes, réessayez dans un instant.', null, { 'Retry-After': '20' }),
      });
      await remplir();
      await fireEvent.press(bouton('Créer mon compte'));
      await act(async () => undefined);

      expect(screen.getByText(/patienter 20 s/)).toBeTruthy();
      expect(estDesactive(bouton('Réessayer dans 20 s'))).toBe(true);

      await fireEvent.press(bouton('Réessayer dans 20 s'));
      expect(serveur.appelsVers('POST /auth/register')).toHaveLength(1);

      await act(async () => {
        jest.advanceTimersByTime(20_500);
      });

      expect(estDesactive(bouton('Créer mon compte'))).toBe(false);
    });
  });
});
