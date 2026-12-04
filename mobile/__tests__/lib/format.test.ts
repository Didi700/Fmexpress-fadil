import { formaterDate, formaterDateHeure, formaterMontant, formaterPoids } from '@/lib/format';

/** Les espaces insécables (U+00A0, U+202F) varient selon la version d'ICU : on compare avec des espaces normaux. */
const norm = (s: string) => s.replace(/[  ]/g, ' ');

describe('formaterMontant (affichage seulement, en euros)', () => {
  it('met en forme un montant du serveur', () => {
    expect(norm(formaterMontant(415))).toBe('415,00 €');
    expect(norm(formaterMontant(1234.5))).toBe('1 234,50 €');
    expect(norm(formaterMontant(0))).toBe('0,00 €');
    expect(norm(formaterMontant(1234567.891))).toBe('1 234 567,89 €');
  });

  it('ne coupe jamais entre le nombre et « € » (espace insécable)', () => {
    expect(formaterMontant(415)).toMatch(/\d[  ]€$/);
  });

  it("n'arrondit pas autrement que l'affichage : aucun calcul, 2 décimales", () => {
    expect(norm(formaterMontant(10.005))).toMatch(/^10,0[01] €$/);
    expect(norm(formaterMontant(0.1 + 0.2))).toBe('0,30 €');
  });

  it('valeur non numérique → tiret, jamais « NaN » ni « undefined »', () => {
    expect(formaterMontant(NaN)).toBe('—');
    expect(formaterMontant(Infinity)).toBe('—');
  });

  it('repli sans Intl : même résultat', () => {
    const original = Intl.NumberFormat;
    (Intl as { NumberFormat: unknown }).NumberFormat = function () {
      throw new Error('Intl indisponible');
    };

    try {
      expect(norm(formaterMontant(1234.5))).toBe('1 234,50 €');
      expect(norm(formaterMontant(-7))).toBe('-7,00 €');
    } finally {
      (Intl as { NumberFormat: unknown }).NumberFormat = original;
    }
  });
});

describe('formaterPoids', () => {
  it('virgule décimale et unité', () => {
    expect(norm(formaterPoids(10.6))).toBe('10,6 kg');
    expect(norm(formaterPoids(10))).toBe('10 kg');
    expect(norm(formaterPoids(0.6))).toBe('0,6 kg');
    expect(norm(formaterPoids(0.333))).toBe('0,33 kg');
    expect(formaterPoids(NaN)).toBe('—');
  });
});

describe('formaterDate / formaterDateHeure', () => {
  // Midi UTC : le même jour dans tous les fuseaux d'Europe et d'Afrique de l'Ouest.
  const iso = '2026-12-04T12:00:00+00:00';

  it('jour, mois abrégé en français, année', () => {
    expect(norm(formaterDate(iso))).toMatch(/^4 déc\.? 2026$/);
    expect(norm(formaterDate('2026-03-15T12:00:00+00:00'))).toBe('15 mars 2026');
    expect(norm(formaterDate('2026-08-15T12:00:00+00:00'))).toBe('15 août 2026');
  });

  it('date + heure', () => {
    expect(norm(formaterDateHeure(iso))).toMatch(/^4 déc\.? 2026 à \d{2}:\d{2}$/);
  });

  it('date absente ou illisible → tiret', () => {
    for (const v of [null, undefined, '', 'pas une date']) {
      expect(formaterDate(v)).toBe('—');
      expect(formaterDateHeure(v)).toBe('—');
    }
  });

  it('repli sans Intl', () => {
    const original = Intl.DateTimeFormat;
    (Intl as { DateTimeFormat: unknown }).DateTimeFormat = function () {
      throw new Error('Intl indisponible');
    };

    try {
      expect(norm(formaterDate('2026-02-10T12:00:00+00:00'))).toBe('10 févr. 2026');
    } finally {
      (Intl as { DateTimeFormat: unknown }).DateTimeFormat = original;
    }
  });
});
