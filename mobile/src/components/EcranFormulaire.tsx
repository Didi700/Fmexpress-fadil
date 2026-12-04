import type { ReactNode } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useMeta } from '@/meta/MetaContext';
import { couleurs, espace } from '@/theme';

import { BrandHeader } from './BrandHeader';

/** Mise en page des écrans de formulaire : en-tête de marque, clavier qui ne masque pas les champs, défilement. */
export function EcranFormulaire({ children }: { children: ReactNode }) {
  const insets = useSafeAreaInsets();
  const { identite } = useMeta();

  return (
    <View style={styles.page}>
      <BrandHeader topInset={insets.top} identite={identite} />
      <KeyboardAvoidingView style={styles.clavier} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView
          keyboardShouldPersistTaps="handled"
          keyboardDismissMode="on-drag"
          contentContainerStyle={[styles.contenu, { paddingBottom: insets.bottom + espace.xl }]}
        >
          {children}
        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.fond },
  clavier: { flex: 1 },
  contenu: { padding: espace.xl, gap: espace.lg },
});
