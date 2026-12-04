/**
 * Formats d'AFFICHAGE en français. Ces fonctions ne font AUCUN calcul de prix : elles mettent en forme une valeur
 * déjà calculée par le serveur (prix_total, total_depense…).
 */

const MOIS_COURTS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

/** Espaces insécables : un montant ne doit jamais se couper entre le nombre et « € ». */
const NBSP = ' ';

function groupeMilliers(entier: string): string {
  return entier.replace(/\B(?=(\d{3})+(?!\d))/g, NBSP);
}

/** 1234.5 → « 1 234,50 € ». */
export function formaterMontant(valeur: number): string {
  if (!Number.isFinite(valeur)) return '—';

  try {
    return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(valeur);
  } catch {
    const [entier = '0', decimales = '00'] = Math.abs(valeur).toFixed(2).split('.');

    return `${valeur < 0 ? '-' : ''}${groupeMilliers(entier)},${decimales}${NBSP}€`;
  }
}

/** 10.6 → « 10,6 kg ». */
export function formaterPoids(kg: number): string {
  if (!Number.isFinite(kg)) return '—';

  const texte = (Math.round(kg * 100) / 100).toString().replace('.', ',');

  return `${texte}${NBSP}kg`;
}

function dateValide(iso: string): Date | null {
  const date = new Date(iso);

  return Number.isNaN(date.getTime()) ? null : date;
}

/** « 4 déc. 2026 ». Date illisible → « — ». */
export function formaterDate(iso: string | null | undefined): string {
  const date = iso ? dateValide(iso) : null;

  if (!date) return '—';

  try {
    return new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' }).format(date);
  } catch {
    return `${date.getDate()} ${MOIS_COURTS[date.getMonth()]} ${date.getFullYear()}`;
  }
}

/** « 4 déc. 2026 à 14:05 ». */
export function formaterDateHeure(iso: string | null | undefined): string {
  const date = iso ? dateValide(iso) : null;

  if (!date) return '—';

  const heure = `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;

  return `${formaterDate(iso)} à ${heure}`;
}
