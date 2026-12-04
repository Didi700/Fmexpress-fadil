import { act, fireEvent, screen, waitFor, within } from '@testing-library/react-native';

import type { SuiviPublic } from '@shared/suivi';

import { EcranSuivi } from '@/features/suivi/EcranSuivi';

import { StockageMemoire, echec, fixture, reponseMoi, succes } from '../helpers/authTest';
import { auth, monterEcran } from '../helpers/ecrans';
import { texteVisible } from '../helpers/texte';

const base: SuiviPublic = fixture('suivi-public').data;
const NUMERO = 'FM2026110001';
const surRetour = jest.fn();

const champ = () => screen.getByTestId('champ-numero');
const rechercher = () => screen.getByRole('button', { name: /^(Rechercher|Réessayer dans \d+ s)$/ });
const estDesactive = (b: ReturnType<typeof rechercher>) => b.props.accessibilityState?.disabled === true;

async function monter(routes: Record<string, unknown>, props: { numeroInitial?: string } = {}, stockage = new StockageMemoire()) {
  return monterEcran((client) => <EcranSuivi client={client} onRetour={surRetour} {...props} />, routes as never, stockage);
}

async function saisirEtRechercher(valeur: string) {
  await fireEvent.changeText(champ(), valeur);
  await fireEvent.press(rechercher());
}

beforeEach(() => surRetour.mockClear());

describe('suivi public : saisie et validation SOUPLE', () => {
  it('écran initial : champ, bouton, aucune requête', async () => {
    const { serveur } = await monter({});

    expect(screen.getByText('Suivre un colis')).toBeTruthy();
    expect(screen.getByText('Rechercher')).toBeTruthy();
    expect(champ().props.autoCapitalize).toBe('characters');
    expect(champ().props.autoCorrect).toBe(false);
    expect(serveur.appelsVers(`GET /suivi/${NUMERO}`)).toHaveLength(0);
  });

  it('champ vide : message sous le champ, aucune requête', async () => {
    const { serveur } = await monter({});
    await fireEvent.press(rechercher());

    expect(screen.getByTestId('champ-numero-erreur').props.children).toBe('Saisissez un numéro de suivi.');
    expect(serveur.appels.filter((a) => a.chemin.startsWith('/suivi'))).toHaveLength(0);
  });

  it.each(['FM123', 'XX2026110001', 'FM1234567890123', '2026110001', 'abc'])('numéro invalide « %s » : refusé localement, aucune requête', async (saisie) => {
    const { serveur } = await monter({});
    await saisirEtRechercher(saisie);

    expect(screen.getByTestId('champ-numero-erreur').props.children).toContain('8 à 12 chiffres');
    expect(serveur.appels.filter((a) => a.chemin.startsWith('/suivi'))).toHaveLength(0);
  });

  it("casse et espaces ignorés : « fm 2026 1100 01 » → requête sur FM2026110001, champ remplacé par la forme envoyée", async () => {
    const { serveur } = await monter({ [`GET /suivi/${NUMERO}`]: succes(base) });
    await saisirEtRechercher('  fm 2026 1100 01  ');

    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());
    expect(serveur.appelsVers(`GET /suivi/${NUMERO}`)).toHaveLength(1);
    expect(champ().props.value).toBe(NUMERO);
  });

  it('la touche « Rechercher » du clavier lance aussi la recherche', async () => {
    const { serveur } = await monter({ [`GET /suivi/${NUMERO}`]: succes(base) });
    await fireEvent.changeText(champ(), NUMERO);
    await fireEvent(champ(), 'submitEditing');

    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());
    expect(serveur.appelsVers(`GET /suivi/${NUMERO}`)).toHaveLength(1);
  });
});

describe('suivi public : résultat', () => {
  it('affiche le colis, le statut (libellé API), le trajet, le destinataire TEL QUE RENVOYÉ, le mode, le poids et le contenu', async () => {
    await monter({ [`GET /suivi/${NUMERO}`]: succes(base) });
    await saisirEtRechercher(NUMERO);
    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());

    const r = within(screen.getByTestId('suivi-resultat'));

    expect(r.getByText(NUMERO)).toBeTruthy();
    expect(within(screen.getByTestId('badge-statut')).getByText('En attente de confirmation')).toBeTruthy();
    expect(r.getByLabelText('Trajet : Paris → Cotonou')).toBeTruthy();
    expect(screen.getByTestId('suivi-destinataire').props.accessibilityLabel).toBe('Destinataire : Koffi M.'); // déjà abrégé par l'API
    expect(r.getByText('Urgente')).toBeTruthy(); // libellé de /meta/tarifs
    expect(r.getByText(/^10,6.kg$/)).toBeTruthy();
    expect(r.getByText('Téléphone portable')).toBeTruthy();
    expect(r.getByText(/^× 2 · 0,6.kg$/)).toBeTruthy();
    expect(r.getByLabelText('En attente de confirmation : en cours')).toBeTruthy();
    expect(r.getByLabelText('Livré : à venir')).toBeTruthy();
  });

  it("le nom du destinataire n'est JAMAIS ré-abrégé ni modifié, même s'il est atypique", async () => {
    const atypique = { ...base, destinataire: { nom: 'Adjovi', ville: 'Porto-Novo' } };
    await monter({ [`GET /suivi/${NUMERO}`]: succes(atypique) });
    await saisirEtRechercher(NUMERO);

    await waitFor(() => expect(screen.getByTestId('suivi-destinataire')).toBeTruthy());
    expect(screen.getByTestId('suivi-destinataire').props.accessibilityLabel).toBe('Destinataire : Adjovi');
  });

  it("aucune donnée privée à l'écran (e-mail, téléphone, adresse) et aucun prix", async () => {
    await monter({ [`GET /suivi/${NUMERO}`]: succes(base) });
    await saisirEtRechercher(NUMERO);
    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());

    const t = texteVisible();

    expect(t).not.toMatch(/@|\+229|Haie Vive|1 rue de la Paix|75001|€/);
  });

  it("route PUBLIQUE : aucun token n'est envoyé, même quand on est connecté", async () => {
    const connecte = new StockageMemoire({ token: '7|JETON-PRIVE', expireLe: '2027-01-01T00:00:00+00:00' });
    const { serveur } = await monter({ 'GET /auth/me': reponseMoi(), [`GET /suivi/${NUMERO}`]: succes(base) }, {}, connecte);
    await waitFor(() => expect(auth.statut).toBe('connecte'));

    await saisirEtRechercher(NUMERO);
    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());

    expect(serveur.appelsVers(`GET /suivi/${NUMERO}`)[0]?.entetes).not.toHaveProperty('Authorization');
  });

  it('fonctionne sans compte : aucune session, aucune requête authentifiée', async () => {
    const { serveur } = await monter({ [`GET /suivi/${NUMERO}`]: succes(base) });
    await saisirEtRechercher(NUMERO);
    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());

    expect(auth.statut).toBe('deconnecte');
    expect(serveur.appels.map((a) => a.chemin).filter((c) => c === '/auth/me')).toHaveLength(0);
  });

  it('envoi annulé : « Envoi annulé », étape Annulée mise en évidence', async () => {
    const annule: SuiviPublic = {
      ...base,
      statut: 'ANNULEE',
      statut_label: 'Annulée',
      timeline: [...base.timeline.map((e) => ({ ...e, atteint: false, actuel: false })), { statut: 'ANNULEE', label: 'Annulée', atteint: true, actuel: true }],
    };
    await monter({ [`GET /suivi/${NUMERO}`]: succes(annule) });
    await saisirEtRechercher(NUMERO);
    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());

    expect(screen.getByText('Envoi annulé')).toBeTruthy();
    expect(screen.getByLabelText('Annulée : annulée')).toBeTruthy();
  });

  it('statut inconnu du serveur : affiché avec son libellé (jamais de plantage)', async () => {
    await monter({ [`GET /suivi/${NUMERO}`]: succes({ ...base, statut: 'EN_DOUANE', statut_label: 'En douane' }) });
    await saisirEtRechercher(NUMERO);

    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());
    expect(within(screen.getByTestId('suivi-resultat')).getByText('En douane')).toBeTruthy();
  });
});

describe('suivi public : 404 générique', () => {
  const message = 'Aucun envoi trouvé avec ce numéro de suivi.';

  it('numéro inconnu : message du serveur, rien de plus, aucun détail', async () => {
    await monter({ 'GET /suivi/FM2026119999': echec(404, message) });
    await saisirEtRechercher('FM2026119999');

    await waitFor(() => expect(screen.getByTestId('suivi-introuvable')).toBeTruthy());
    expect(screen.getByText(message)).toBeTruthy();
    expect(screen.getByText('Vérifiez le numéro saisi puis réessayez.')).toBeTruthy();
    expect(screen.queryByTestId('suivi-resultat')).toBeNull();
  });

  it("un résultat précédent disparaît dès qu'une nouvelle recherche aboutit à un 404", async () => {
    await monter({ [`GET /suivi/${NUMERO}`]: succes(base), 'GET /suivi/FM2026119999': echec(404, message) });
    await saisirEtRechercher(NUMERO);
    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());

    await saisirEtRechercher('FM2026119999');

    await waitFor(() => expect(screen.getByTestId('suivi-introuvable')).toBeTruthy());
    expect(screen.queryByTestId('suivi-resultat')).toBeNull();
  });

  it("même présentation pour tout 404, quel que soit le numéro (pas de fuite sur l'existence)", async () => {
    const rendus: string[] = [];

    for (const numero of ['FM2026119999', 'FM12345678', 'FM999999999999']) {
      await monter({ [`GET /suivi/${numero}`]: echec(404, message) });
      await saisirEtRechercher(numero);
      await waitFor(() => expect(screen.getByTestId('suivi-introuvable')).toBeTruthy());
      rendus.push(texteVisible(screen.getByTestId('suivi-introuvable').props.children as never) || within(screen.getByTestId('suivi-introuvable')).getByText(message).props.children);
    }

    expect(new Set(rendus).size).toBe(1);
  });
});

describe('suivi public : 429 (20 requêtes par minute)', () => {
  beforeEach(() => jest.useFakeTimers());
  afterEach(() => jest.useRealTimers());

  const limite = () => echec(429, 'Trop de requêtes, réessayez dans un instant.', null, { 'Retry-After': '42' });

  it('compte à rebours issu de Retry-After, bouton désactivé pendant l\'attente puis réactivé', async () => {
    const { serveur } = await monter({ [`GET /suivi/${NUMERO}`]: limite() });
    await saisirEtRechercher(NUMERO);
    await act(async () => undefined);

    expect(screen.getByTestId('compte-a-rebours')).toBeTruthy();
    expect(screen.getByText(/patienter 42 s/)).toBeTruthy();
    expect(estDesactive(rechercher())).toBe(true);
    expect(rechercher().props.accessibilityState).toBeDefined();
    expect(screen.getByRole('button', { name: 'Réessayer dans 42 s' })).toBeTruthy();

    // Appuyer pendant l'attente n'envoie rien.
    await fireEvent.press(rechercher());
    expect(serveur.appelsVers(`GET /suivi/${NUMERO}`)).toHaveLength(1);

    await act(async () => {
      jest.advanceTimersByTime(12_000);
    });
    expect(screen.getByText(/patienter 30 s/)).toBeTruthy();

    await act(async () => {
      jest.advanceTimersByTime(30_500);
    });

    expect(screen.queryByTestId('compte-a-rebours')).toBeNull();
    expect(estDesactive(rechercher())).toBe(false);
    expect(screen.getByText('Rechercher')).toBeTruthy();
  });

  it("la touche « Rechercher » du CLAVIER ne contourne pas le compte à rebours", async () => {
    const { serveur } = await monter({ [`GET /suivi/${NUMERO}`]: limite() });
    await saisirEtRechercher(NUMERO);
    await act(async () => undefined);
    expect(screen.getByTestId('compte-a-rebours')).toBeTruthy();

    await fireEvent(champ(), 'submitEditing');
    await fireEvent(champ(), 'submitEditing');

    expect(serveur.appelsVers(`GET /suivi/${NUMERO}`)).toHaveLength(1);
  });

  it('après le décompte, une nouvelle recherche fonctionne', async () => {
    let appel = 0;
    await monter({ [`GET /suivi/${NUMERO}`]: () => (++appel === 1 ? limite() : succes(base)) });
    await saisirEtRechercher(NUMERO);
    await act(async () => undefined);
    await act(async () => {
      jest.advanceTimersByTime(43_000);
    });

    await fireEvent.press(rechercher());
    await act(async () => undefined);

    expect(screen.getByTestId('suivi-resultat')).toBeTruthy();
  });

  it('sans en-tête Retry-After : le message du serveur, sans compte à rebours inventé', async () => {
    await monter({ [`GET /suivi/${NUMERO}`]: echec(429, 'Trop de requêtes, réessayez dans un instant.') });
    await saisirEtRechercher(NUMERO);
    await act(async () => undefined);

    expect(screen.queryByTestId('compte-a-rebours')).toBeNull();
    expect(screen.getByText('Trop de requêtes, réessayez dans un instant.')).toBeTruthy();
    expect(estDesactive(rechercher())).toBe(false);
  });
});

describe('suivi public : erreurs réseau et serveur', () => {
  it('réseau coupé : message français, « Réessayer » relance la recherche', async () => {
    let enLigne = false;
    await monter({ [`GET /suivi/${NUMERO}`]: () => (enLigne ? succes(base) : new TypeError('Network request failed')) });
    await saisirEtRechercher(NUMERO);

    await waitFor(() => expect(screen.getByTestId('suivi-erreur')).toBeTruthy());
    expect(screen.getByText(/Impossible de joindre le serveur/)).toBeTruthy();

    enLigne = true;
    await fireEvent.press(screen.getByRole('button', { name: 'Réessayer' }));
    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());
  });

  it('500 : message générique, jamais le texte du serveur', async () => {
    await monter({ [`GET /suivi/${NUMERO}`]: echec(500, 'SQLSTATE[HY000] fuite') });
    await saisirEtRechercher(NUMERO);

    await waitFor(() => expect(screen.getByTestId('suivi-erreur')).toBeTruthy());
    expect(texteVisible()).not.toContain('SQLSTATE');
    expect(screen.getByText(/Le serveur rencontre un problème/)).toBeTruthy();
  });

  it('réponse inattendue du serveur : message générique', async () => {
    await monter({ [`GET /suivi/${NUMERO}`]: succes({ n: 'importe quoi' }) });
    await saisirEtRechercher(NUMERO);

    await waitFor(() => expect(screen.getByTestId('suivi-erreur')).toBeTruthy());
    expect(screen.getByText(/Réponse inattendue du serveur/)).toBeTruthy();
  });
});

describe('suivi public : ouverture depuis un envoi, annulation, navigation', () => {
  it("numéro fourni à l'ouverture (depuis l'accueil) : recherche automatique, sans appuyer", async () => {
    const { serveur } = await monter({ [`GET /suivi/${NUMERO}`]: succes(base) }, { numeroInitial: NUMERO });

    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());
    expect(serveur.appelsVers(`GET /suivi/${NUMERO}`)).toHaveLength(1);
    expect(champ().props.value).toBe(NUMERO);
  });

  it('numéro initial mal formé : message sous le champ, aucune requête', async () => {
    const { serveur } = await monter({}, { numeroInitial: 'pas-un-numero' });

    await waitFor(() => expect(screen.getByTestId('champ-numero-erreur')).toBeTruthy());
    expect(serveur.appels.filter((a) => a.chemin.startsWith('/suivi'))).toHaveLength(0);
  });

  it("une réponse arrivée après une recherche plus récente est ignorée (pas de résultat périmé)", async () => {
    const reponses: Record<string, () => void> = {};
    await monter({
      'GET /suivi/FM2026110001': () => new Promise<Response>((r) => (reponses.premier = () => r(succes({ ...base, numero_suivi: 'FM2026110001' })))),
      'GET /suivi/FM2026110002': () => new Promise<Response>((r) => (reponses.second = () => r(succes({ ...base, numero_suivi: 'FM2026110002' })))),
    });

    // La touche « Rechercher » du clavier reste active pendant une recherche : la seconde remplace la première.
    await fireEvent.changeText(champ(), 'FM2026110001');
    await fireEvent(champ(), 'submitEditing');
    await fireEvent.changeText(champ(), 'FM2026110002');
    await fireEvent(champ(), 'submitEditing');

    await act(async () => reponses.second?.());
    await act(async () => reponses.premier?.()); // arrive en retard

    await waitFor(() => expect(screen.getByTestId('suivi-resultat')).toBeTruthy());
    expect(within(screen.getByTestId('suivi-resultat')).getByText('FM2026110002')).toBeTruthy();
    expect(screen.queryByText('FM2026110001', { exact: true })).toBeNull();
  });

  it('quitter l\'écran annule la requête en cours', async () => {
    let signal: AbortSignal | undefined;
    const { serveur, unmount } = await monter({ [`GET /suivi/${NUMERO}`]: () => new Promise<Response>(() => undefined) });
    const brut = serveur.fetchImpl as unknown as jest.Mock;
    const original = brut.getMockImplementation()!;
    brut.mockImplementation((url: string, init: RequestInit) => {
      if (url.includes('/suivi/')) signal = init.signal as AbortSignal;

      return original(url, init);
    });

    await saisirEtRechercher(NUMERO);
    expect(signal?.aborted).toBe(false);

    await unmount();
    expect(signal?.aborted).toBe(true);
  });

  it('« ← Retour » appelle la navigation', async () => {
    await monter({});
    await fireEvent.press(screen.getByRole('button', { name: '← Retour' }));

    expect(surRetour).toHaveBeenCalledTimes(1);
  });
});
