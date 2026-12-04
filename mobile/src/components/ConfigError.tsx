import { StyleSheet, Text, View } from 'react-native';

import { couleurs, espace, rayon, typo } from '@/theme';

/** Écran affiché quand la configuration est invalide (ex. EXPO_PUBLIC_API_URL absente). N'affiche jamais la valeur reçue. */
export function ConfigError({ raison }: { raison: string }) {
  return (
    <View accessibilityRole="alert" style={styles.carte} testID="config-erreur">
      <Text style={styles.titre}>Configuration de l'application incomplète</Text>
      <Text style={styles.texte}>{raison}</Text>
      <Text style={styles.aide}>
        Vérifiez le fichier mobile/.env (modèle : mobile/.env.example), puis relancez avec « npm run start:propre ».
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  carte: {
    backgroundColor: couleurs.erreurFond,
    borderColor: couleurs.erreur,
    borderWidth: 1,
    borderRadius: rayon.md,
    padding: espace.lg,
    gap: espace.sm,
  },
  titre: { color: couleurs.erreur, fontSize: typo.corps, fontWeight: '700' },
  texte: { color: couleurs.texte, fontSize: typo.corps },
  aide: { color: couleurs.texteSecondaire, fontSize: typo.petit },
});
