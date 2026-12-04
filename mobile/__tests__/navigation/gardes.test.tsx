import { act, screen, waitFor } from '@testing-library/react-native';
import { renderRouter } from 'expo-router/testing-library';
import { Text } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { AuthProvider, useAuth, type ValeurAuth } from '@/auth/AuthContext';
import { MetaProvider } from '@/meta/MetaContext';
import { Racine } from '@/navigation/Racine';

import { StockageMemoire, clientDeTest, fauxServeur, fixture, reponseDeconnexion, reponseMoi, reponseNonAuthentifie, succes } from '../helpers/authTest';


const MAINTENANT = Date.UTC(2026, 11, 4, 12, 0, 0);
let auth!: ValeurAuth;

/** Écrans factices : seul compte ce que le routeur AFFICHE selon l'état d'authentification. */
const Page = (texte: string) => () => <Text>{texte}</Text>;
function Espion() {
  auth = useAuth();

  return null;
}

function disposition(routes: Parameters<typeof fauxServeur>[0], stockage: StockageMemoire) {
  const serveur = fauxServeur({ 'GET /meta/tarifs': succes(fixture('meta-tarifs').data), ...routes });
  const client = clientDeTest(serveur.fetchImpl);

  return {
    serveur,
    routes: {
      _layout: () => (
        <SafeAreaProvider initialMetrics={{ frame: { x: 0, y: 0, width: 390, height: 844 }, insets: { top: 0, left: 0, right: 0, bottom: 0 } }}>
          <MetaProvider client={client}>
            <AuthProvider client={client} stockage={stockage} maintenant={() => MAINTENANT}>
              <Espion />
              <Racine />
            </AuthProvider>
          </MetaProvider>
        </SafeAreaProvider>
      ),
      '(app)/_layout': () => {
        const { Slot } = require('expo-router');

        return <Slot />;
      },
      '(app)/index': Page('PAGE ACCUEIL CONNECTÉ'),
      '(app)/envois': Page('PAGE ENVOIS'),
      suivi: Page('PAGE SUIVI PUBLIC'),
      '(public)/_layout': () => {
        const { Slot } = require('expo-router');

        return <Slot />;
      },
      '(public)/connexion': Page('PAGE CONNEXION'),
      '(public)/inscription': Page('PAGE INSCRIPTION'),
    },
  };
}

const sessionValide = () => new StockageMemoire({ token: '7|valide', expireLe: '2027-01-01T00:00:00+00:00' });

describe('gardes de navigation (vrai routeur Expo Router)', () => {
  it('démarrage : écran de chargement tant que la session n\'est pas vérifiée, aucun écran métier', async () => {
    let finir: () => void = () => undefined;
    const d = disposition({}, sessionValide());
    (d.serveur.fetchImpl as unknown as jest.Mock).mockImplementation((url: string) =>
      url.endsWith('/auth/me') ? new Promise<Response>((r) => (finir = () => r(reponseMoi()))) : Promise.resolve(succes(fixture('meta-tarifs').data)),
    );

    await renderRouter(d.routes, { initialUrl: '/' });
    await act(async () => undefined);

    expect(screen.getByTestId('ecran-chargement')).toBeTruthy();
    expect(screen.queryByText('PAGE ACCUEIL CONNECTÉ')).toBeNull();
    expect(screen.queryByText('PAGE CONNEXION')).toBeNull();

    await act(async () => finir());
    await waitFor(() => expect(screen.getByText('PAGE ACCUEIL CONNECTÉ')).toBeTruthy());
  });

  it("non connecté : la page connectée « / » est INACCESSIBLE, redirection vers la connexion", async () => {
    const d = disposition({}, new StockageMemoire());
    await renderRouter(d.routes, { initialUrl: '/' });

    await waitFor(() => expect(screen.getByText('PAGE CONNEXION')).toBeTruthy());
    expect(screen.queryByText('PAGE ACCUEIL CONNECTÉ')).toBeNull();
  });

  it("non connecté : un lien direct vers une page connectée (/envois) est refusé", async () => {
    const d = disposition({}, new StockageMemoire());
    await renderRouter(d.routes, { initialUrl: '/envois' });

    await waitFor(() => expect(screen.getByText('PAGE CONNEXION')).toBeTruthy());
    expect(screen.queryByText('PAGE ENVOIS')).toBeNull();
  });

  it("non connecté : l'inscription reste accessible", async () => {
    const d = disposition({}, new StockageMemoire());
    await renderRouter(d.routes, { initialUrl: '/inscription' });

    await waitFor(() => expect(screen.getByText('PAGE INSCRIPTION')).toBeTruthy());
  });

  it('suivi public : accessible SANS compte (lien direct, aucune redirection vers la connexion)', async () => {
    const d = disposition({}, new StockageMemoire());
    await renderRouter(d.routes, { initialUrl: '/suivi' });

    await waitFor(() => expect(screen.getByText('PAGE SUIVI PUBLIC')).toBeTruthy());
    expect(screen.queryByText('PAGE CONNEXION')).toBeNull();
  });

  it('suivi public : accessible AUSSI une fois connecté (ni redirigé vers l\'accueil)', async () => {
    const d = disposition({ 'GET /auth/me': reponseMoi() }, sessionValide());
    await renderRouter(d.routes, { initialUrl: '/suivi' });

    await waitFor(() => expect(screen.getByText('PAGE SUIVI PUBLIC')).toBeTruthy());
    expect(screen.queryByText('PAGE ACCUEIL CONNECTÉ')).toBeNull();
    expect(auth.statut).toBe('connecte');
  });

  it('suivi public avec un numéro en paramètre (/suivi?numero=…) : la page reçoit la route', async () => {
    const d = disposition({}, new StockageMemoire());
    await renderRouter(d.routes, { initialUrl: '/suivi?numero=FM2026110001' });

    await waitFor(() => expect(screen.getByText('PAGE SUIVI PUBLIC')).toBeTruthy());
  });

  it('connecté : arrive sur l\'accueil, et les pages publiques (/connexion) sont INACCESSIBLES', async () => {
    const d = disposition({ 'GET /auth/me': reponseMoi() }, sessionValide());
    await renderRouter(d.routes, { initialUrl: '/connexion' });

    await waitFor(() => expect(screen.getByText('PAGE ACCUEIL CONNECTÉ')).toBeTruthy());
    expect(screen.queryByText('PAGE CONNEXION')).toBeNull();
  });

  it("déconnexion : retour immédiat à la connexion, les pages connectées ne sont plus accessibles", async () => {
    const d = disposition({ 'GET /auth/me': reponseMoi(), 'POST /auth/logout': reponseDeconnexion() }, sessionValide());
    await renderRouter(d.routes, { initialUrl: '/' });
    await waitFor(() => expect(screen.getByText('PAGE ACCUEIL CONNECTÉ')).toBeTruthy());

    await act(async () => auth.deconnecter());

    await waitFor(() => expect(screen.getByText('PAGE CONNEXION')).toBeTruthy());
    expect(screen.queryByText('PAGE ACCUEIL CONNECTÉ')).toBeNull();
  });

  it('session invalide au démarrage (401 sur /auth/me) : connexion, jamais l\'accueil', async () => {
    const d = disposition({ 'GET /auth/me': reponseNonAuthentifie() }, sessionValide());
    await renderRouter(d.routes, { initialUrl: '/' });

    await waitFor(() => expect(screen.getByText('PAGE CONNEXION')).toBeTruthy());
    expect(screen.queryByText('PAGE ACCUEIL CONNECTÉ')).toBeNull();
  });

  it('vérification impossible (réseau) : écran dédié avec « Réessayer », aucun écran métier', async () => {
    const d = disposition({ 'GET /auth/me': new TypeError('hors ligne') }, sessionValide());
    await renderRouter(d.routes, { initialUrl: '/' });

    await waitFor(() => expect(screen.getByTestId('ecran-verification-impossible')).toBeTruthy());
    expect(screen.getByText('Impossible de vérifier votre session')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Réessayer' })).toBeTruthy();
    expect(screen.queryByText('PAGE ACCUEIL CONNECTÉ')).toBeNull();
    expect(screen.queryByText('PAGE CONNEXION')).toBeNull();
  });
});
