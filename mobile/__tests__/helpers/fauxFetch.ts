/** Outils de test : fausses réponses `fetch` (sans réseau). */

export interface ReponseSimulee {
  status: number;
  /** Objet (envoyé en JSON) ou texte brut (ex. page HTML d'erreur). */
  corps?: unknown;
  entetes?: Record<string, string>;
}

export function reponse({ status, corps, entetes = {} }: ReponseSimulee): Response {
  const texte = corps === undefined ? '' : typeof corps === 'string' ? corps : JSON.stringify(corps);
  const minuscules = Object.fromEntries(Object.entries(entetes).map(([k, v]) => [k.toLowerCase(), v]));

  return {
    status,
    ok: status >= 200 && status < 300,
    headers: { get: (nom: string) => minuscules[nom.toLowerCase()] ?? null },
    text: async () => texte,
  } as unknown as Response;
}

export const succes = <T,>(data: T, message = 'OK') => reponse({ status: 200, corps: { success: true, message, data, errors: null } });

export const echec = (status: number, message: string, errors: unknown = null, entetes: Record<string, string> = {}) =>
  reponse({ status, corps: { success: false, message, data: null, errors }, entetes });

/** `fetch` simulé qui renvoie les réponses dans l'ordre (la dernière est répétée). */
export function fauxFetch(...reponses: Array<Response | Error>): jest.Mock<Promise<Response>, [string, RequestInit]> {
  let i = 0;

  return jest.fn(async (_url: string, _init: RequestInit) => {
    const suivante = reponses[Math.min(i++, reponses.length - 1)];

    if (suivante instanceof Error) throw suivante;
    if (!suivante) throw new Error('fauxFetch : aucune réponse configurée');

    return suivante;
  });
}

/** `fetch` qui ne répond jamais et se termine (comme le vrai) quand son signal est annulé. */
export function fetchSansReponse(): jest.Mock<Promise<Response>, [string, RequestInit]> {
  return jest.fn(
    (_url: string, init: RequestInit) =>
      new Promise<Response>((_resolve, rejeter) => {
        init.signal?.addEventListener('abort', () => rejeter(new Error('Aborted')));
      }),
  );
}
