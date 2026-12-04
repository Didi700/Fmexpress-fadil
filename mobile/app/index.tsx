import { StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { BrandHeader } from '@/components/BrandHeader';
import { ConfigError } from '@/components/ConfigError';
import { lireConfiguration } from '@/config/env';
import { couleurs, espace, rayon, typo } from '@/theme';

const configuration = lireConfiguration();

/** Écran provisoire de l'étape 3.1 (socle technique). Les vrais écrans arrivent aux étapes suivantes. */
export default function Accueil() {
  const insets = useSafeAreaInsets();

  return (
    <View style={styles.page}>
      <BrandHeader topInset={insets.top} />

      <View style={styles.contenu}>
        {configuration.ok ? (
          <View style={styles.carte} testID="config-ok">
            <Text style={styles.titre}>Socle technique prêt ✓</Text>
            <Text style={styles.texte}>La configuration de l'application est valide.</Text>
            {__DEV__ ? (
              <Text style={styles.detail}>
                Serveur : {configuration.hote} ({configuration.https ? 'HTTPS' : 'HTTP, développement'})
              </Text>
            ) : null}
            <Text style={styles.detail}>Les écrans (connexion, envois, suivi…) arrivent aux étapes suivantes.</Text>
          </View>
        ) : (
          <ConfigError raison={configuration.raison} />
        )}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.fond },
  contenu: { padding: espace.xl },
  carte: {
    backgroundColor: couleurs.surface,
    borderColor: couleurs.bordure,
    borderWidth: 1,
    borderRadius: rayon.md,
    padding: espace.lg,
    gap: espace.sm,
  },
  titre: { color: couleurs.succes, fontSize: typo.corps, fontWeight: '700' },
  texte: { color: couleurs.texte, fontSize: typo.corps },
  detail: { color: couleurs.texteSecondaire, fontSize: typo.petit },
});
