import { ErreurIntrouvable, ErreurReponseInvalide, creerClientApi } from '@/api';
import { lireDashboard } from '@/api/dashboard';
import { lireSuiviPublic } from '@/api/suivi';

import { echec, fauxFetch, succes } from '../helpers/fauxFetch';
import { fixture } from '../helpers/authTest';

const client = (f: ReturnType<typeof fauxFetch>, token: string | null = 'JETON') =>
  creerClientApi({ baseUrl: 'http://api.test/api/v1', fetchImpl: f as unknown as typeof fetch, obtenirToken: () => token });

describe('lireDashboard', () => {
  const dashboard = fixture('dashboard').data;

  it('GET /dashboard avec le token ; renvoie les données du serveur telles quelles', async () => {
    const f = fauxFetch(succes(dashboard));
    const r = await lireDashboard(client(f));

    expect(f.mock.calls[0]?.[0]).toBe('http://api.test/api/v1/dashboard');
    expect((f.mock.calls[0]?.[1].headers as Record<string, string>).Authorization).toBe('Bearer JETON');
    expect(r).toEqual(dashboard);
  });

  it.each([
    ['sans stats', { derniers_envois: [] }],
    ['envois en objet', { stats: dashboard.stats, derniers_envois: {} }],
    ['statistique non numérique', { stats: { ...dashboard.stats, total_depense: '415' }, derniers_envois: [] }],
    ['statistique manquante', { stats: { total_envois: 1, en_cours: 1, livres: 0 }, derniers_envois: [] }],
    ['envoi sans numéro', { stats: dashboard.stats, derniers_envois: [{ id: 1, statut: 'LIVRE', prix_total: 1 }] }],
    ['prix non numérique', { stats: dashboard.stats, derniers_envois: [{ ...dashboard.derniers_envois[0], prix_total: 'abc' }] }],
    ['données nulles', null],
  ])('réponse mal formée (%s) → ErreurReponseInvalide', async (_cas, data) => {
    await expect(lireDashboard(client(fauxFetch(succes(data))))).rejects.toBeInstanceOf(ErreurReponseInvalide);
  });

  it('accepte une liste vide', async () => {
    const vide = { stats: { total_envois: 0, en_cours: 0, livres: 0, total_depense: 0 }, derniers_envois: [] };

    await expect(lireDashboard(client(fauxFetch(succes(vide))))).resolves.toEqual(vide);
  });
});

describe('lireSuiviPublic', () => {
  const suivi = fixture('suivi-public').data;

  it("route PUBLIQUE : aucun token n'est envoyé, même connecté ; numéro encodé", async () => {
    const f = fauxFetch(succes(suivi));
    await lireSuiviPublic(client(f), 'FM2026110001');

    expect(f.mock.calls[0]?.[0]).toBe('http://api.test/api/v1/suivi/FM2026110001');
    expect(f.mock.calls[0]?.[1].headers).not.toHaveProperty('Authorization');
  });

  it('un numéro avec des caractères dangereux ne peut pas sortir du chemin', async () => {
    const f = fauxFetch(succes(suivi));
    await lireSuiviPublic(client(f), '../auth/me?x=1#y');

    expect(f.mock.calls[0]?.[0]).toBe('http://api.test/api/v1/suivi/..%2Fauth%2Fme%3Fx%3D1%23y');
  });

  it('404 générique → ErreurIntrouvable avec le message du serveur', async () => {
    const f = fauxFetch(echec(404, 'Aucun envoi trouvé avec ce numéro de suivi.'));

    await expect(lireSuiviPublic(client(f), 'FM2026119999')).rejects.toBeInstanceOf(ErreurIntrouvable);
  });

  it.each([
    ['sans timeline', { ...suivi, timeline: undefined }],
    ['sans articles', { ...suivi, articles: 'x' }],
    ['sans numéro', { ...suivi, numero_suivi: 3 }],
    ['nulles', null],
  ])('réponse mal formée (%s) → ErreurReponseInvalide', async (_cas, data) => {
    await expect(lireSuiviPublic(client(fauxFetch(succes(data))), 'FM2026110001')).rejects.toBeInstanceOf(ErreurReponseInvalide);
  });
});
