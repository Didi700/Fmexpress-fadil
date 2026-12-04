import { StyleSheet, Text, View } from 'react-native';

import type { EtapeSuivi } from '@shared/envoi';

import { couleurs, drapeaux, espace, typo } from '@/theme';

/**
 * Chronologie d'un envoi. Les étapes (libellés, franchies, en cours) viennent de l'API ; un envoi annulé se termine
 * par l'étape « Annulée » (rouge). L'état est dit en toutes lettres (VoiceOver) et par une marque, pas par la couleur seule.
 */
export function FilSuivi({ etapes }: { etapes: EtapeSuivi[] }) {
  return (
    <View testID="fil-suivi">
      {etapes.map((etape, index) => {
        const annulee = etape.statut === 'ANNULEE';
        const derniere = index === etapes.length - 1;
        const etat = annulee ? 'annulée' : etape.actuel ? 'en cours' : etape.atteint ? 'franchie' : 'à venir';
        const couleur = annulee ? drapeaux.benin.rouge : etape.atteint || etape.actuel ? couleurs.secondaire : couleurs.bordure;

        return (
          <View key={`${etape.statut}-${index}`} style={styles.ligne} accessible accessibilityLabel={`${etape.label} : ${etat}`} testID={`etape-${etape.statut}`}>
            <View style={styles.colonne}>
              <View style={[styles.point, etape.actuel ? styles.pointActuel : null, { backgroundColor: etape.atteint || etape.actuel ? couleur : couleurs.surface, borderColor: couleur }]}>
                <Text style={styles.marque}>{annulee ? '✕' : etape.atteint ? '✓' : ''}</Text>
              </View>
              {!derniere ? <View style={[styles.trait, { backgroundColor: etape.atteint && !etape.actuel ? couleurs.secondaire : couleurs.bordure }]} /> : null}
            </View>
            <View style={styles.texte}>
              <Text style={[styles.libelle, etape.actuel ? styles.libelleActuel : null, !etape.atteint && !etape.actuel ? styles.libelleAVenir : null]}>{etape.label}</Text>
              {etape.actuel ? <Text style={[styles.etat, annulee ? styles.etatAnnulee : null]}>{annulee ? 'Envoi annulé' : 'Étape en cours'}</Text> : null}
            </View>
          </View>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  ligne: { flexDirection: 'row', gap: espace.md, minHeight: 48 },
  colonne: { alignItems: 'center', width: 24 },
  point: { width: 22, height: 22, borderRadius: 11, borderWidth: 2, alignItems: 'center', justifyContent: 'center' },
  pointActuel: { width: 26, height: 26, borderRadius: 13, borderWidth: 3 },
  marque: { color: couleurs.surDegrade, fontSize: 12, fontWeight: '800' },
  trait: { flex: 1, width: 2, marginVertical: 2 },
  texte: { flex: 1, paddingBottom: espace.md },
  libelle: { color: couleurs.texte, fontSize: typo.corps },
  libelleActuel: { fontWeight: '800' },
  libelleAVenir: { color: couleurs.texteSecondaire },
  etat: { color: couleurs.succes, fontSize: typo.petit, fontWeight: '600' },
  etatAnnulee: { color: couleurs.erreur },
});
