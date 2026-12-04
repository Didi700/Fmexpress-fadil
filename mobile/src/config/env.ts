/**
 * Configuration lue au démarrage : URL de base de l'API (variable EXPO_PUBLIC_API_URL).
 *
 *  - Jamais écrite en dur dans le code : elle vient de mobile/.env (ignoré par git).
 *  - Développement : HTTP accepté (IP locale du Mac). Production : HTTPS UNIQUEMENT.
 *  - Une URL avec identifiants (utilisateur:motdepasse@hôte) est refusée : ce serait un secret dans le bundle.
 *  - Les messages d'erreur ne répètent JAMAIS la valeur reçue.
 */

export type ConfigurationApi =
  | { ok: true; url: string; hote: string; https: boolean }
  | { ok: false; raison: string };

const refus = (raison: string): ConfigurationApi => ({ ok: false, raison });

const MOTIF_URL = /^(https?):\/\/([^/?#\s]+)((?:\/[^?#\s]*)?)$/i;
const MOTIF_HOTE = /^(?:\[[0-9a-f:.]+\]|[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)(?::(\d{1,5}))?$/i;

export function validerApiUrl(brut: string | undefined, options: { production: boolean }): ConfigurationApi {
  const valeur = (brut ?? '').trim();

  if (valeur === '') {
    return refus('La variable EXPO_PUBLIC_API_URL est absente ou vide.');
  }

  if (/[?#]/.test(valeur)) {
    return refus("L'URL de l'API ne doit contenir ni paramètres (?) ni ancre (#).");
  }

  const correspondance = MOTIF_URL.exec(valeur);

  if (!correspondance) {
    return refus("L'URL de l'API doit commencer par http:// ou https://, suivi d'un nom d'hôte.");
  }

  const schema = (correspondance[1] ?? '').toLowerCase();
  const autorite = correspondance[2] ?? '';
  const chemin = correspondance[3] ?? '';

  if (autorite.includes('@')) {
    return refus("L'URL de l'API ne doit pas contenir d'identifiants (utilisateur:motdepasse@).");
  }

  const hote = MOTIF_HOTE.exec(autorite);

  if (!hote) {
    return refus("Le nom d'hôte de l'URL de l'API n'est pas valide.");
  }

  if (hote[1] !== undefined) {
    const port = Number(hote[1]);

    if (port < 1 || port > 65535) {
      return refus("Le port de l'URL de l'API doit être compris entre 1 et 65535.");
    }
  }

  if (options.production && schema !== 'https') {
    return refus("En production, seule une URL https:// est acceptée pour l'API.");
  }

  return {
    ok: true,
    url: `${schema}://${autorite}${chemin.replace(/\/+$/, '')}`,
    hote: autorite,
    https: schema === 'https',
  };
}

/**
 * Lecture de la configuration réelle. `process.env.EXPO_PUBLIC_API_URL` doit rester écrit en notation
 * pointée : Expo ne remplace (inline) que cette forme dans le bundle.
 */
export function lireConfiguration(): ConfigurationApi {
  return validerApiUrl(process.env.EXPO_PUBLIC_API_URL, { production: !__DEV__ });
}
