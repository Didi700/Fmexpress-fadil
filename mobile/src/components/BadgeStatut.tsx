import { StyleSheet, Text, View } from 'react-native';

import { espace, rayon, styleStatut, typo } from '@/theme';

/** Pastille de statut : le LIBELLÉ vient de l'API (statut_label), la couleur du code. Texte toujours présent (pas de couleur seule). */
export function BadgeStatut({ code, libelle }: { code: string; libelle: string }) {
  const { fond, texte } = styleStatut(code);

  return (
    <View style={[styles.badge, { backgroundColor: fond }]} accessibilityLabel={`Statut : ${libelle}`} testID="badge-statut">
      <Text style={[styles.texte, { color: texte }]}>{libelle}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  badge: { alignSelf: 'flex-start', borderRadius: rayon.pilule, paddingHorizontal: espace.md, paddingVertical: espace.xs },
  texte: { fontSize: typo.petit, fontWeight: '700' },
});
