import { StyleSheet, Text, View } from 'react-native';

import { couleurs, espace, rayon, typo } from '@/theme';

import { Bouton } from './Bouton';

/** Message d'erreur (français) avec, si possible, un bouton « Réessayer ». */
export function BlocErreur({ message, titre, onReessayer, testID = 'bloc-erreur' }: { message: string; titre?: string; onReessayer?: () => void; testID?: string }) {
  return (
    <View accessibilityRole="alert" style={styles.carte} testID={testID}>
      {titre ? <Text style={styles.titre}>{titre}</Text> : null}
      <Text style={styles.texte}>{message}</Text>
      {onReessayer ? <Bouton titre="Réessayer" onPress={onReessayer} variante="contour" /> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  carte: { backgroundColor: couleurs.erreurFond, borderColor: couleurs.erreur, borderWidth: 1, borderRadius: rayon.md, padding: espace.lg, gap: espace.sm },
  titre: { color: couleurs.erreur, fontSize: typo.corps, fontWeight: '700' },
  texte: { color: couleurs.texte, fontSize: typo.corps },
});
