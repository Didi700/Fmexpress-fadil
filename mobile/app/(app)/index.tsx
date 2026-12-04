import { ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useAuth } from '@/auth/AuthContext';
import { BrandHeader } from '@/components/BrandHeader';
import { Bouton } from '@/components/Bouton';
import { DebugApi } from '@/components/DebugApi';
import { DebugSession } from '@/components/DebugSession';
import { useMeta } from '@/meta/MetaContext';
import { couleurs, espace, rayon, typo } from '@/theme';

/** Accueil connecté PROVISOIRE (étape 3.3) : le tableau de bord arrive à l'étape 3.4. */
export default function AccueilConnecte() {
  const insets = useSafeAreaInsets();
  const { identite } = useMeta();
  const { utilisateur, deconnecter } = useAuth();

  return (
    <View style={styles.page}>
      <BrandHeader topInset={insets.top} identite={identite} />

      <ScrollView contentContainerStyle={styles.contenu}>
        <View style={styles.carte} testID="accueil-connecte">
          <Text accessibilityRole="header" style={styles.titre}>
            Bonjour {utilisateur?.prenom} 👋
          </Text>
          <Text style={styles.texte}>Vous êtes connecté(e) avec {utilisateur?.email}.</Text>
          <Text style={styles.detail}>Les écrans (tableau de bord, envois, suivi…) arrivent aux étapes suivantes.</Text>
        </View>

        <Bouton titre="Se déconnecter" onPress={() => void deconnecter()} variante="contour" />

        {__DEV__ ? <DebugSession /> : null}
        {__DEV__ ? <DebugApi /> : null}
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.fond },
  contenu: { padding: espace.xl, gap: espace.lg },
  carte: { backgroundColor: couleurs.surface, borderColor: couleurs.bordure, borderWidth: 1, borderRadius: rayon.md, padding: espace.lg, gap: espace.sm },
  titre: { color: couleurs.texte, fontSize: typo.titre - 6, fontWeight: '800' },
  texte: { color: couleurs.texte, fontSize: typo.corps },
  detail: { color: couleurs.texteSecondaire, fontSize: typo.petit },
});
