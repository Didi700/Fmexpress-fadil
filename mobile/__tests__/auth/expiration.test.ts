import { estExpiree } from '@/auth/expiration';

describe('expiration de la session (30 jours)', () => {
  const t = Date.UTC(2026, 11, 4, 12, 0, 0);

  it('pas encore expirée avant l\'échéance, expirée à l\'échéance et après', () => {
    expect(estExpiree(new Date(t + 1000).toISOString(), t)).toBe(false);
    expect(estExpiree(new Date(t).toISOString(), t)).toBe(true);
    expect(estExpiree(new Date(t - 1000).toISOString(), t)).toBe(true);
  });

  it('sans date ou avec une date illisible : jamais expirée localement (le serveur tranchera par un 401)', () => {
    expect(estExpiree(null, t)).toBe(false);
    expect(estExpiree(undefined, t)).toBe(false);
    expect(estExpiree('', t)).toBe(false);
    expect(estExpiree('pas une date', t)).toBe(false);
  });

  it('une session de 30 jours est valide le 29ᵉ jour et expirée le 31ᵉ', () => {
    const debut = Date.UTC(2026, 0, 1);
    const fin = new Date(debut + 30 * 86_400_000).toISOString();

    expect(estExpiree(fin, debut + 29 * 86_400_000)).toBe(false);
    expect(estExpiree(fin, debut + 31 * 86_400_000)).toBe(true);
  });
});
