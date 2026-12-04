import { MOTIF_NUMERO, normaliserNumero, validerNumero } from '@/features/suivi/numero';

describe('numéro de suivi : saisie souple (comme l\'API : FM + 8 à 12 chiffres)', () => {
  it.each([
    ['FM2026110001', 'FM2026110001'],
    ['fm2026110001', 'FM2026110001'],
    ['  FM2026110001  ', 'FM2026110001'],
    ['fm 2026 1100 01', 'FM2026110001'],
    ['Fm\t2026\n110001', 'FM2026110001'],
    ['FM 2026110001', 'FM2026110001'], // espace insécable
    ['\u200BFM2026110001\uFEFF', 'FM2026110001'], // caractères invisibles collés
    ['FM12345678', 'FM12345678'], // 8 chiffres : minimum
    ['FM123456789012', 'FM123456789012'], // 12 chiffres : maximum
  ])('« %s » est accepté et devient « %s »', (saisie, attendu) => {
    expect(validerNumero(saisie)).toEqual({ ok: true, numero: attendu });
  });

  it.each([
    ['vide', ''],
    ['espaces seuls', '   '],
    ['7 chiffres (trop court)', 'FM1234567'],
    ['13 chiffres (trop long)', 'FM1234567890123'],
    ['sans « FM »', '2026110001'],
    ['mauvais préfixe', 'XX2026110001'],
    ['lettres dans les chiffres', 'FM2026ABC001'],
    ['tiret interdit', 'FM-2026110001'],
    ['caractères spéciaux', 'FM2026110001;DROP TABLE'],
    ['injection de chemin', '../../auth/me'],
    ['FM seul', 'FM'],
  ])('refuse : %s', (_cas, saisie) => {
    expect(validerNumero(saisie).ok).toBe(false);
  });

  it('messages en français : saisie vide, puis format', () => {
    expect(validerNumero('')).toEqual({ ok: false, message: 'Saisissez un numéro de suivi.' });

    const r = validerNumero('FM123');

    expect(r.ok).toBe(false);
    expect(!r.ok && r.message).toContain('8 à 12 chiffres');
  });

  it('même motif que l\'API (/^FM\\d{8,12}$/)', () => {
    expect(MOTIF_NUMERO.source).toBe('^FM\\d{8,12}$');
  });

  it('un numéro validé ne contient que des caractères sûrs pour une URL', () => {
    const r = validerNumero(' fm 2026 1100 01 ');

    expect(r.ok && encodeURIComponent(r.numero)).toBe('FM2026110001');
  });

  it('normaliserNumero : idempotent', () => {
    expect(normaliserNumero(normaliserNumero(' fm 12 '))).toBe('FM12');
  });
});
