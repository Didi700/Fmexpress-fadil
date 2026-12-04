import { act, fireEvent, screen, waitFor, within } from '@testing-library/react-native';

import type { Dashboard, Envoi } from '@shared/envoi';

import { EcranAccueil } from '@/features/accueil/EcranAccueil';

import { StockageMemoire, echec, fixture, reponseDeconnexion, reponseMoi, reponseNonAuthentifie, succes } from '../helpers/authTest';
import { auth, monterEcran } from '../helpers/ecrans';
import { texteVisible } from '../helpers/texte';

const mockPush = jest.fn();

jest.mock('expo-router', () => ({ useRouter: () => ({ push: mockPush, back: jest.fn(), replace: jest.fn(), canGoBack: () => true }) }));

const norm = (s: unknown) => String(s).replace(/[  ]/g, ' ');
const base: Dashboard = fixture('dashboard').data;
const envoi = (n: number, surcharge: Partial<Envoi> = {}): Envoi => ({
  ...base.derniers_envois[0]!,
  id: n,
  numero_suivi: `FM20261100${String(n).padStart(2, '0')}`,
  ...surcharge,
});

const session = () => new StockageMemoire({ token: '7|JETON-VALIDE', expireLe: '2027-01-01T00:00:00+00:00' });
const tableau = (d: Partial<Dashboard> = {}): Dashboard => ({ ...base, ...d });

async function monter(routes: Record<string, unknown>) {
  return monterEcran((client) => <EcranAccueil client={client} />, { 'GET /auth/me': reponseMoi(), 'POST /auth/logout': reponseDeconnexion(), ...routes } as never, session(), { seulementConnecte: true });
}

const texteAffiche = () => texteVisible();

beforeEach(() => mockPush.mockClear());

describe("écran d'accueil : tableau de bord", () => {
  it('chargement : indicateur et message, pas de données, puis les données', async () => {
    let finir: () => void = () => undefined;
    await monter({ 'GET /dashboard': () => new Promise<Response>((r) => (finir = () => r(succes(base)))) });

    await waitFor(() => expect(screen.getByTestId('accueil-chargement')).toBeTruthy());
    expect(screen.getByText('Chargement de votre tableau de bord…')).toBeTruthy();
    expect(screen.queryByTestId('accueil-stats')).toBeNull();

    await act(async () => finir());
    await waitFor(() => expect(screen.getByTestId('accueil-stats')).toBeTruthy());
    expect(screen.queryByTestId('accueil-chargement')).toBeNull();
  });

  it('affiche les statistiques et les envois TELS QUE RENVOYÉS par le serveur', async () => {
    const donnees = tableau({
      stats: { total_envois: 12, en_cours: 4, livres: 7, total_depense: 1234.5 },
      derniers_envois: [envoi(1), envoi(2, { statut: 'LIVRE', statut_label: 'Livré', prix_total: 99.9 })],
    });
    await monter({ 'GET /dashboard': succes(donnees) });

    await waitFor(() => expect(screen.getByTestId('accueil-stats')).toBeTruthy());
    expect(screen.getByTestId('stat-total').props.accessibilityLabel).toBe('Envois : 12');
    expect(screen.getByTestId('stat-en-cours').props.accessibilityLabel).toBe('En cours : 4');
    expect(screen.getByTestId('stat-livres').props.accessibilityLabel).toBe('Livrés : 7');
    expect(norm(screen.getByTestId('stat-depense').props.accessibilityLabel)).toBe('Dépensé : 1 234,50 €, hors envois annulés');
    expect(screen.getByText('Bonjour Awa 👋')).toBeTruthy();

    expect(screen.getByText('FM2026110001')).toBeTruthy();
    expect(screen.getByText('FM2026110002')).toBeTruthy();
    expect(screen.getByText('Livré')).toBeTruthy();
    expect(screen.getAllByText('Paris → Cotonou')).toHaveLength(2);
  });

  it("AUCUN calcul de prix : un total volontairement incohérent avec la liste est affiché tel quel", async () => {
    const donnees = tableau({
      stats: { total_envois: 2, en_cours: 2, livres: 0, total_depense: 999.99 }, // ≠ 100 + 200
      derniers_envois: [envoi(1, { prix_total: 100 }), envoi(2, { prix_total: 200 })],
    });
    await monter({ 'GET /dashboard': succes(donnees) });
    await waitFor(() => expect(screen.getByTestId('accueil-stats')).toBeTruthy());

    const t = texteAffiche();

    expect(t).toContain('999,99 €');
    expect(t).toContain('100,00 €');
    expect(t).toContain('200,00 €');
    expect(t).not.toContain('300,00 €');
  });

  it('chaque carte montre numéro, statut (libellé API), trajet, mode (libellé de /meta/tarifs), date, paiement et montant', async () => {
    await monter({ 'GET /dashboard': succes(tableau({ derniers_envois: [envoi(1, { mode_livraison: 'URGENTE', statut_paiement_label: 'Payé' })] })) });
    await waitFor(() => expect(screen.getByTestId('envoi-1')).toBeTruthy());

    const carte = within(screen.getByTestId('envoi-1'));

    expect(carte.getByText('FM2026110001')).toBeTruthy();
    expect(carte.getByText(/^415,00.€$/)).toBeTruthy();
    expect(carte.getByText('En attente de confirmation')).toBeTruthy();
    expect(carte.getByText('Paris → Cotonou')).toBeTruthy();
    expect(norm(screen.getByTestId('envoi-1').props.accessibilityLabel)).toContain('de Paris à Cotonou, 415,00 €');
    expect(screen.getByText(/Urgente · créé le .* · paiement : Payé/)).toBeTruthy();
  });

  it("liste vide : message d'invitation, statistiques à zéro", async () => {
    const vide = tableau({ stats: { total_envois: 0, en_cours: 0, livres: 0, total_depense: 0 }, derniers_envois: [] });
    await monter({ 'GET /dashboard': succes(vide) });

    await waitFor(() => expect(screen.getByTestId('accueil-vide')).toBeTruthy());
    expect(screen.getByText("Vous n'avez pas encore d'envoi.")).toBeTruthy();
    expect(screen.getByTestId('stat-total').props.accessibilityLabel).toBe('Envois : 0');
  });

  it('dix envois : tous affichés', async () => {
    await monter({ 'GET /dashboard': succes(tableau({ derniers_envois: Array.from({ length: 10 }, (_, i) => envoi(i + 1)) })) });

    await waitFor(() => expect(screen.getByTestId('envoi-10')).toBeTruthy());
    for (let i = 1; i <= 10; i++) expect(screen.getByTestId(`envoi-${i}`)).toBeTruthy();
  });

  it('envoyé avec le token, une seule fois au chargement', async () => {
    const { serveur } = await monter({ 'GET /dashboard': succes(base) });
    await waitFor(() => expect(screen.getByTestId('accueil-stats')).toBeTruthy());

    expect(serveur.appelsVers('GET /dashboard')).toHaveLength(1);
    expect(serveur.appelsVers('GET /dashboard')[0]?.entetes.Authorization).toBe('Bearer 7|JETON-VALIDE');
  });

  it('erreur réseau au premier chargement : message français + « Réessayer », qui recharge', async () => {
    let enLigne = false;
    await monter({ 'GET /dashboard': () => (enLigne ? succes(base) : new TypeError('Network request failed')) });

    await waitFor(() => expect(screen.getByTestId('accueil-erreur')).toBeTruthy());
    expect(screen.getByText('Impossible de charger votre tableau de bord')).toBeTruthy();
    expect(screen.getByText(/Impossible de joindre le serveur/)).toBeTruthy();
    expect(screen.queryByTestId('accueil-stats')).toBeNull();

    enLigne = true;
    await fireEvent.press(screen.getByRole('button', { name: 'Réessayer' }));
    await waitFor(() => expect(screen.getByTestId('accueil-stats')).toBeTruthy());
  });

  it("erreur serveur (500) : message générique, jamais le texte du serveur", async () => {
    await monter({ 'GET /dashboard': echec(500, 'SQLSTATE[HY000] mot de passe de la base') });

    await waitFor(() => expect(screen.getByTestId('accueil-erreur')).toBeTruthy());
    expect(screen.getByText(/Le serveur rencontre un problème/)).toBeTruthy();
    expect(texteAffiche()).not.toContain('SQLSTATE');
  });

  it('actualisation (tirer pour actualiser) : les nouvelles données remplacent les anciennes', async () => {
    let appel = 0;
    await monter({
      'GET /dashboard': () => succes(tableau({ stats: { total_envois: ++appel, en_cours: 0, livres: 0, total_depense: 0 }, derniers_envois: [] })),
    });
    await waitFor(() => expect(screen.getByTestId('stat-total').props.accessibilityLabel).toBe('Envois : 1'));

    const defilement = screen.getByTestId('accueil-defilement');
    await act(async () => defilement.props.refreshControl.props.onRefresh());

    await waitFor(() => expect(screen.getByTestId('stat-total').props.accessibilityLabel).toBe('Envois : 2'));
  });

  it("actualisation ÉCHOUÉE : les données déjà affichées sont conservées, avec un avertissement", async () => {
    let enLigne = true;
    await monter({ 'GET /dashboard': () => (enLigne ? succes(tableau({ derniers_envois: [envoi(1)] })) : new TypeError('hors ligne')) });
    await waitFor(() => expect(screen.getByTestId('envoi-1')).toBeTruthy());

    enLigne = false;
    await act(async () => screen.getByTestId('accueil-defilement').props.refreshControl.props.onRefresh());

    await waitFor(() => expect(screen.getByTestId('accueil-erreur-actualisation')).toBeTruthy());
    expect(screen.getByText('Actualisation impossible')).toBeTruthy();
    expect(screen.getByText(/peuvent ne pas être à jour/)).toBeTruthy();
    expect(screen.getByTestId('envoi-1')).toBeTruthy(); // toujours là
    expect(screen.getByTestId('accueil-stats')).toBeTruthy();
  });

  it('401 (session révoquée) : retour automatique à la connexion avec le motif', async () => {
    await monter({ 'GET /dashboard': reponseNonAuthentifie() });

    await waitFor(() => expect(auth.statut).toBe('deconnecte'));
    expect(auth.motif).toBe('session_expiree');
  });

  it("toucher un envoi ouvre le suivi avec son numéro", async () => {
    await monter({ 'GET /dashboard': succes(tableau({ derniers_envois: [envoi(5)] })) });
    await waitFor(() => expect(screen.getByTestId('envoi-5')).toBeTruthy());

    await fireEvent.press(screen.getByTestId('envoi-5'));

    expect(mockPush).toHaveBeenCalledWith({ pathname: '/suivi', params: { numero: 'FM2026110005' } });
  });

  it('« Suivre un colis par son numéro » ouvre le suivi public', async () => {
    await monter({ 'GET /dashboard': succes(base) });
    await waitFor(() => expect(screen.getByTestId('accueil-stats')).toBeTruthy());

    await fireEvent.press(screen.getByRole('button', { name: 'Suivre un colis par son numéro' }));

    expect(mockPush).toHaveBeenCalledWith('/suivi');
  });

  it('« Se déconnecter » ramène à la connexion', async () => {
    await monter({ 'GET /dashboard': succes(base) });
    await waitFor(() => expect(screen.getByTestId('accueil-stats')).toBeTruthy());

    await fireEvent.press(screen.getByRole('button', { name: 'Se déconnecter' }));

    await waitFor(() => expect(auth.statut).toBe('deconnecte'));
  });
});
