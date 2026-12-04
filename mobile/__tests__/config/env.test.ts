import { validerApiUrl } from '@/config/env';

const dev = { production: false };
const prod = { production: true };

describe("validation de l'URL de l'API (EXPO_PUBLIC_API_URL)", () => {
  it('accepte une URL HTTP locale en développement', () => {
    const r = validerApiUrl('http://192.168.1.19:8000/api/v1', dev);
    expect(r).toEqual({ ok: true, url: 'http://192.168.1.19:8000/api/v1', hote: '192.168.1.19:8000', https: false });
  });

  it('accepte HTTPS en développement comme en production', () => {
    expect(validerApiUrl('https://api.fmexpress.example/api/v1', dev)).toMatchObject({ ok: true, https: true });
    expect(validerApiUrl('https://api.fmexpress.example/api/v1', prod)).toMatchObject({ ok: true, https: true });
  });

  it('retire les barres finales et met le schéma en minuscules', () => {
    expect(validerApiUrl('  HTTP://Mon-Mac.local:8000/api/v1//  ', dev)).toMatchObject({
      ok: true,
      url: 'http://Mon-Mac.local:8000/api/v1',
    });
  });

  it('accepte une adresse IPv6 entre crochets et une URL sans chemin', () => {
    expect(validerApiUrl('http://[::1]:8000/api/v1', dev)).toMatchObject({ ok: true, hote: '[::1]:8000' });
    expect(validerApiUrl('https://exemple.fr', prod)).toMatchObject({ ok: true, url: 'https://exemple.fr' });
  });

  it.each([undefined, '', '   '])('refuse une valeur absente ou vide (%p)', (valeur) => {
    expect(validerApiUrl(valeur, dev)).toEqual({ ok: false, raison: expect.stringContaining('absente ou vide') });
  });

  it.each([
    ['sans schéma', '192.168.1.19:8000/api/v1'],
    ['schéma non web', 'ftp://exemple.fr/api'],
    ['schéma file', 'file:///etc/passwd'],
    ['schéma javascript', 'javascript:alert(1)'],
    ['sans hôte', 'http:///api/v1'],
    ['avec espace', 'http://exa mple.fr/api'],
    ['hôte invalide', 'http://exemple_.fr/api'],
  ])('refuse une URL mal formée : %s', (_cas, valeur) => {
    expect(validerApiUrl(valeur, dev).ok).toBe(false);
  });

  it.each(['http://exemple.fr:0/api', 'http://exemple.fr:70000/api', 'http://exemple.fr:99999/api'])(
    'refuse un port hors de 1-65535 (%s)',
    (valeur) => {
      expect(validerApiUrl(valeur, dev)).toEqual({ ok: false, raison: expect.stringContaining('port') });
    },
  );

  it('refuse les paramètres et les ancres', () => {
    expect(validerApiUrl('http://exemple.fr/api?cle=1', dev).ok).toBe(false);
    expect(validerApiUrl('http://exemple.fr/api#ancre', dev).ok).toBe(false);
  });

  it("refuse les identifiants dans l'URL et ne les répète jamais dans le message", () => {
    const r = validerApiUrl('https://admin:MotDePasseSecret@exemple.fr/api', prod);

    expect(r.ok).toBe(false);
    expect(JSON.stringify(r)).not.toContain('MotDePasseSecret');
    expect(JSON.stringify(r)).not.toContain('admin');
    expect(r).toEqual({ ok: false, raison: expect.stringContaining('identifiants') });
  });

  it("refuse HTTP en production, sans jamais afficher l'URL reçue", () => {
    const r = validerApiUrl('http://192.168.1.19:8000/api/v1', prod);

    expect(r).toEqual({ ok: false, raison: expect.stringContaining('https://') });
    expect(JSON.stringify(r)).not.toContain('192.168');
  });

  it("aucun message d'erreur ne contient la valeur saisie", () => {
    for (const valeur of ['ftp://secret-hote.test/x', 'http://secret-hote.test:99999/x', 'http://secret-hote.test/x?t=1', 'secret-hote.test']) {
      const r = validerApiUrl(valeur, dev);
      expect(r.ok).toBe(false);
      expect(JSON.stringify(r)).not.toContain('secret-hote');
    }
  });
});
