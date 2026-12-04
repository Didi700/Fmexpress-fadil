import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useAuth } from '@/auth/AuthContext';
import { useMeta } from '@/meta/MetaContext';
import { couleurs, espace, rayon, typo } from '@/theme';

import { BrandHeader } from './BrandHeader';
import { Bouton } from './Bouton';

/** Affiché pendant la lecture et la validation de la session au démarrage. */
export function EcranChargement() {
  const insets = useSafeAreaInsets();
  const { identite } = useMeta();

  return (
    <View style={styles.page} testID="ecran-chargement">
      <BrandHeader topInset={insets.top} identite={identite} />
      <View style={styles.centre} accessibilityLiveRegion="polite">
        <ActivityIndicator size="large" color={couleurs.primaire} />
        <Text style={styles.texte}>Vérification de votre session…</Text>
      </View>
    </View>
  );
}

/** Réseau coupé ou serveur indisponible au démarrage : la session n'a pas pu être vérifiée. */
export function EcranVerificationImpossible() {
  const insets = useSafeAreaInsets();
  const { identite } = useMeta();
  const { erreurVerification, reessayerVerification, abandonnerSession } = useAuth();

  return (
    <View style={styles.page} testID="ecran-verification-impossible">
      <BrandHeader topInset={insets.top} identite={identite} />
      <View style={styles.contenu}>
        <View accessibilityRole="alert" style={styles.carte}>
          <Text style={styles.titre}>Impossible de vérifier votre session</Text>
          <Text style={styles.texte}>{erreurVerification?.message ?? 'Une erreur est survenue.'}</Text>
        </View>
        <Bouton titre="Réessayer" onPress={reessayerVerification} />
        <Bouton titre="Se connecter avec un autre compte" onPress={() => void abandonnerSession()} variante="contour" />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.fond },
  centre: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: espace.md },
  contenu: { padding: espace.xl, gap: espace.lg },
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
});
