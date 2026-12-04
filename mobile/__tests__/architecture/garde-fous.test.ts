import fs from 'node:fs';
import path from 'node:path';

/**
 * Garde-fous d'architecture : échouent si le code de l'application (app/ et src/) viole une règle du projet.
 * Les tests eux-mêmes et shared/types (qui DÉCRIVENT l'API) ne sont pas analysés.
 */
const racine = path.resolve(__dirname, '../..');

function fichiers(dossier: string): string[] {
  return fs.readdirSync(dossier, { withFileTypes: true }).flatMap((entree) => {
    const chemin = path.join(dossier, entree.name);

    if (entree.isDirectory()) return fichiers(chemin);

    return /\.(ts|tsx)$/.test(entree.name) ? [chemin] : [];
  });
}

const code = ['app', 'src'].flatMap((d) => fichiers(path.join(racine, d))).map((chemin) => ({
  chemin: path.relative(racine, chemin),
  texte: fs.readFileSync(chemin, 'utf8'),
}));

/** Lignes (numérotées) du code qui correspondent à un motif. */
const occurrences = (motif: RegExp) =>
  code.flatMap(({ chemin, texte }) =>
    texte.split('\n').flatMap((ligne, i) => (motif.test(ligne) ? [`${chemin}:${i + 1}  ${ligne.trim()}`] : [])),
  );

describe("garde-fous d'architecture", () => {
  it("analyse bien des fichiers (le test n'est pas vide)", () => {
    expect(code.length).toBeGreaterThanOrEqual(5);
  });

  it("aucun caractère invisible ou de contrôle de direction dans le code (espaces de largeur nulle, BOM, marques bidirectionnelles) : tout doit être lisible, échappements écrits en clair", () => {
    // Classes écrites avec des échappements : ce fichier ne contient lui-même aucun caractère invisible.
    expect(occurrences(/[\u200B-\u200F\u202A-\u202E\u2060-\u2064\u2066-\u2069\uFEFF]/)).toEqual([]);
  });

  it("AUCUN calcul de prix : ni « .prix », ni « multiplicateur », ni « assurance_taux » (l'affichage tel que renvoyé reste permis)", () => {
    expect(occurrences(/\.\s*prix(?![_\w])|\[\s*['"]prix['"]\s*\]|multiplicateur|assurance_taux/)).toEqual([]);
  });

  it("aucun code de debug dans la production : le mot « debug » n'apparaît nulle part dans app/ ni src/ (code, noms de fichiers, commentaires)", () => {
    expect(occurrences(/debug/i)).toEqual([]);
    expect(code.map((f) => f.chemin).filter((chemin) => /debug/i.test(chemin))).toEqual([]);
  });

  it("un SEUL client d'API : fetch( n'est appelé que dans src/api/client.ts", () => {
    expect(occurrences(/\bfetch\s*\(/).filter((l) => !l.startsWith(path.join('src', 'api', 'client.ts')))).toEqual([]);
    expect(occurrences(/XMLHttpRequest|axios/)).toEqual([]);
  });

  it("les écrans et composants n'importent pas les détails du client (ils passent par @/api ou les hooks)", () => {
    expect(occurrences(/from\s+['"]@\/api\/client['"]/).filter((l) => !l.startsWith(path.join('src', 'api')))).toEqual([]);
  });

  it("aucune ARITHMÉTIQUE sur un montant du serveur (prix_*, total_depense, valeur_declaree) : on affiche, on ne calcule pas", () => {
    const montant = '(?:prix_\\w+|total_depense|valeur_declaree|prix_total|stats\\.total_depense)';

    expect(occurrences(new RegExp(`\\b${montant}\\b\\s*[-+*/%]\\s*[\\w(]|[\\w)]\\s*[-+*/%]\\s*[\\w.]*\\b${montant}\\b`))).toEqual([]);
    expect(occurrences(/\.reduce\([^)]*(prix|montant|total_depense)/)).toEqual([]);
  });

  it("expo-secure-store n'est importé que par src/auth/stockage.ts (un seul point d'accès au Keychain)", () => {
    expect(occurrences(/(from|require\()\s*\(?['"]expo-secure-store['"]/).filter((l) => !l.startsWith(path.join('src', 'auth', 'stockage.ts')))).toEqual([]);
  });

  it("le mot de passe n'est jamais journalisé ni mis dans un état global (pas de « password » dans console, AsyncStorage ou contexte)", () => {
    expect(occurrences(/(console|AsyncStorage|SecureStore)[^\n]*password/i)).toEqual([]);
  });

  it('le token ne passe jamais par AsyncStorage (expo-secure-store uniquement)', () => {
    expect(occurrences(/(from|require\()\s*\(?['"]@react-native-async-storage|\bAsyncStorage\s*\.\s*(get|set|remove|multi|clear)/i)).toEqual([]);
  });

  it("aucun console.* : rien ne doit fuiter dans les journaux (un logger dédié filtrera, voir 3.2)", () => {
    expect(occurrences(/\bconsole\s*\./)).toEqual([]);
  });

  it("aucune adresse d'API écrite en dur (IP, localhost, URL http(s) complète)", () => {
    expect(occurrences(/https?:\/\/(\d{1,3}\.){3}\d{1,3}|\blocalhost\b|192\.168\.|https?:\/\/[a-z0-9.-]+\.[a-z]{2,}\//i)).toEqual([]);
  });

  it("les imports depuis @shared sont des « import type » : @shared n'existe pas à l'exécution (hors de la racine Metro)", () => {
    expect(occurrences(/from\s+['"]@shared\//).filter((l) => !/(import|export)\s+type\b/.test(l))).toEqual([]);
  });

  it("aucun secret apparent (jeton Bearer, clé d'API) dans le code", () => {
    expect(occurrences(/Bearer\s+[A-Za-z0-9._-]{12,}|\b\d+\|[A-Za-z0-9]{30,}|api[_-]?key\s*[:=]/i)).toEqual([]);
  });
});
