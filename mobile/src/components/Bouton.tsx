import { ActivityIndicator, Pressable, StyleSheet, Text } from 'react-native';

import { couleurs, espace, rayon, typo } from '@/theme';

interface Props {
  titre: string;
  onPress: () => void;
  desactive?: boolean;
  chargement?: boolean;
  variante?: 'plein' | 'contour';
}

export function Bouton({ titre, onPress, desactive = false, chargement = false, variante = 'plein' }: Props) {
  const inactif = desactive || chargement;
  const plein = variante === 'plein';

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled: inactif, busy: chargement }}
      disabled={inactif}
      onPress={onPress}
      style={({ pressed }) => [
        styles.base,
        plein ? styles.plein : styles.contour,
        inactif && styles.inactif,
        pressed && !inactif && styles.appuye,
      ]}
    >
      {chargement ? <ActivityIndicator color={plein ? couleurs.surDegrade : couleurs.primaire} /> : null}
      <Text style={[styles.texte, plein ? styles.textePlein : styles.texteContour]}>{titre}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  base: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: espace.sm,
    minHeight: 44, // zone tactile recommandée par Apple
    paddingHorizontal: espace.lg,
    borderRadius: rayon.md,
  },
  plein: { backgroundColor: couleurs.primaire },
  contour: { backgroundColor: couleurs.surface, borderWidth: 1, borderColor: couleurs.primaire },
  inactif: { opacity: 0.5 },
  appuye: { opacity: 0.8 },
  texte: { fontSize: typo.corps, fontWeight: '600' },
  textePlein: { color: couleurs.surDegrade },
  texteContour: { color: couleurs.primaire },
});
