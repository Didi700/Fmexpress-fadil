import { useState, type Ref } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View, type TextInputInstance, type TextInputProps } from 'react-native';

import { couleurs, espace, rayon, typo } from '@/theme';

interface Props
  extends Pick<
    TextInputProps,
    'autoComplete' | 'textContentType' | 'keyboardType' | 'returnKeyType' | 'onSubmitEditing' | 'autoCapitalize' | 'maxLength' | 'editable' | 'autoCorrect'
  > {
  label: string;
  valeur: string;
  onChangeText: (texte: string) => void;
  /** Message d'erreur affiché SOUS le champ. */
  erreur?: string;
  /** Champ de mot de passe : masqué, avec un bouton Afficher / Masquer. */
  secure?: boolean;
  inputRef?: Ref<TextInputInstance>;
  testID?: string;
}

export function ChampTexte({ label, valeur, onChangeText, erreur, secure = false, inputRef, testID, ...reste }: Props) {
  const [visible, setVisible] = useState(false);
  const masque = secure && !visible;

  return (
    <View style={styles.groupe}>
      <Text style={styles.label}>{label}</Text>

      <View style={[styles.zone, erreur ? styles.zoneErreur : null]}>
        <TextInput
          ref={inputRef}
          testID={testID}
          accessibilityLabel={label}
          accessibilityHint={erreur}
          value={valeur}
          onChangeText={onChangeText}
          secureTextEntry={masque}
          // Un mot de passe n'est ni corrigé, ni suggéré, ni mémorisé par le clavier.
          autoCorrect={secure ? false : reste.autoCorrect}
          spellCheck={secure ? false : undefined}
          style={styles.saisie}
          placeholderTextColor={couleurs.texteSecondaire}
          {...reste}
        />
        {secure ? (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
            onPress={() => setVisible((v) => !v)}
            hitSlop={8}
            style={styles.bascule}
          >
            <Text style={styles.basculeTexte}>{visible ? 'Masquer' : 'Afficher'}</Text>
          </Pressable>
        ) : null}
      </View>

      {erreur ? (
        <Text accessibilityRole="alert" style={styles.erreur} testID={testID ? `${testID}-erreur` : undefined}>
          {erreur}
        </Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  groupe: { gap: espace.xs },
  label: { color: couleurs.texte, fontSize: typo.petit, fontWeight: '600' },
  zone: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: couleurs.surface,
    borderColor: couleurs.bordure,
    borderWidth: 1,
    borderRadius: rayon.md,
    minHeight: 48,
    paddingHorizontal: espace.md,
  },
  zoneErreur: { borderColor: couleurs.erreur, borderWidth: 2 },
  saisie: { flex: 1, color: couleurs.texte, fontSize: typo.corps, paddingVertical: espace.sm },
  bascule: { paddingLeft: espace.md, minHeight: 44, justifyContent: 'center' },
  basculeTexte: { color: couleurs.primaire, fontSize: typo.petit, fontWeight: '600' },
  erreur: { color: couleurs.erreur, fontSize: typo.petit },
});
