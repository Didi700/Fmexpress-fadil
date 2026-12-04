import { LinearGradient } from 'expo-linear-gradient';
import { StyleSheet, Text, View } from 'react-native';

import { IDENTITE_PAR_DEFAUT, type Identite } from '@/config/identite';
import { couleurs, drapeaux, espace, typo } from '@/theme';

interface Props {
  identite?: Identite;
  /** Marge haute (zone sûre de l'iPhone : encoche / Dynamic Island). */
  topInset?: number;
}

/** Bande tricolore décorative : France (bleu, blanc, rouge) puis Bénin (vert, jaune, rouge). */
function BandesDrapeaux() {
  const bande = (couleur: string, cle: string) => <View key={cle} style={[styles.bande, { backgroundColor: couleur }]} />;

  return (
    <View style={styles.bandes} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      {[drapeaux.france.bleu, drapeaux.france.blanc, drapeaux.france.rouge].map((c, i) => bande(c, `fr${i}`))}
      {[drapeaux.benin.vert, drapeaux.benin.jaune, drapeaux.benin.rouge].map((c, i) => bande(c, `bj${i}`))}
    </View>
  );
}

export function BrandHeader({ identite = IDENTITE_PAR_DEFAUT, topInset = 0 }: Props) {
  return (
    <View>
      <LinearGradient
        colors={couleurs.degrade}
        start={{ x: 0, y: 0 }}
        end={{ x: 1, y: 1 }}
        style={[styles.degrade, { paddingTop: topInset + espace.xl }]}
      >
        <Text accessibilityRole="header" style={styles.nom}>
          {identite.nom}
        </Text>
        <Text style={styles.sousTitre}>{identite.sous_titre}</Text>
        <Text style={styles.slogan}>{identite.slogan}</Text>
      </LinearGradient>
      <BandesDrapeaux />
    </View>
  );
}

const styles = StyleSheet.create({
  degrade: {
    paddingHorizontal: espace.xl,
    paddingBottom: espace.xl,
  },
  nom: {
    color: couleurs.surDegrade,
    fontSize: typo.titre,
    fontWeight: '800',
    letterSpacing: 1,
  },
  sousTitre: {
    color: couleurs.surDegrade,
    fontSize: typo.sousTitre,
    fontWeight: '600',
    letterSpacing: 2,
    marginTop: espace.xs,
  },
  slogan: {
    color: couleurs.surDegrade,
    fontSize: typo.petit,
    fontStyle: 'italic',
    marginTop: espace.sm,
  },
  bandes: {
    flexDirection: 'row',
    height: 6,
  },
  bande: {
    flex: 1,
  },
});
