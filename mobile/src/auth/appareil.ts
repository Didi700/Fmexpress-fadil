import { Platform } from 'react-native';

import type { StockageSession } from './stockage';

/**
 * Nom d'appareil envoyé à la connexion (device_name) : « ios- » + identifiant aléatoire court.
 * Aucune donnée personnelle (ni nom de l'iPhone, ni modèle, ni e-mail). Conservé dans le Keychain pour rester
 * stable : l'API remplace le token portant le même nom, donc un seul token par installation.
 */

const ALPHABET = 'abcdefghijklmnopqrstuvwxyz0123456789';
export const LONGUEUR_ID = 8;

/** Identifiant aléatoire (aucun lien avec l'utilisateur). Utilise crypto.getRandomValues s'il existe. */
export function genererIdCourt(aleatoire: () => number[] = octetsAleatoires): string {
  return aleatoire()
    .slice(0, LONGUEUR_ID)
    .map((n) => ALPHABET[n % ALPHABET.length])
    .join('');
}

function octetsAleatoires(): number[] {
  const octets = new Uint8Array(LONGUEUR_ID);
  const crypto = (globalThis as { crypto?: { getRandomValues?: (a: Uint8Array) => Uint8Array } }).crypto;

  if (crypto?.getRandomValues) {
    crypto.getRandomValues(octets);
  } else {
    for (let i = 0; i < octets.length; i++) octets[i] = Math.floor(Math.random() * 256);
  }

  return Array.from(octets);
}

export const MOTIF_DEVICE_NAME = /^(ios|android|web)-[a-z0-9]{8}$/;

export async function nomAppareil(stockage: StockageSession, generer: () => string = genererIdCourt): Promise<string> {
  let id = await stockage.lireIdInstallation();

  if (!id || !/^[a-z0-9]{8}$/.test(id)) {
    id = generer();

    try {
      await stockage.ecrireIdInstallation(id);
    } catch {
      // Non persistant : sans gravité, un nouvel identifiant sera simplement généré la prochaine fois.
    }
  }

  return `${Platform.OS}-${id}`;
}
