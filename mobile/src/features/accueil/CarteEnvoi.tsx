import { Pressable, StyleSheet, Text, View } from 'react-native';

import type { Envoi } from '@shared/envoi';

import { BadgeStatut } from '@/components/BadgeStatut';
import { formaterDate, formaterMontant } from '@/lib/format';
import { couleurs, espace, rayon, typo } from '@/theme';

interface Props {
  envoi: Envoi;
  /** Libellé du mode de livraison (venu de /meta/tarifs) ; à défaut, le code. */
  modeLibelle: string;
  onOuvrir: (numero: string) => void;
}

/** Un envoi de la liste d'accueil. Montant et statuts : tels que renvoyés par l'API, rien n'est recalculé. */
export function CarteEnvoi({ envoi, modeLibelle, onOuvrir }: Props) {
  const montant = formaterMontant(envoi.prix_total);

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Envoi ${envoi.numero_suivi}, ${envoi.statut_label}, de ${envoi.expediteur_ville} à ${envoi.destinataire_ville}, ${montant}. Ouvrir le suivi`}
      onPress={() => onOuvrir(envoi.numero_suivi)}
      style={({ pressed }) => [styles.carte, pressed ? styles.appuyee : null]}
      testID={`envoi-${envoi.id}`}
    >
      <View style={styles.entete}>
        <Text style={styles.numero}>{envoi.numero_suivi}</Text>
        <Text style={styles.montant}>{montant}</Text>
      </View>

      <BadgeStatut code={envoi.statut} libelle={envoi.statut_label} />

      <Text style={styles.trajet}>
        {envoi.expediteur_ville} → {envoi.destinataire_ville}
      </Text>
      <Text style={styles.detail}>
        {modeLibelle} · créé le {formaterDate(envoi.created_at)} · paiement : {envoi.statut_paiement_label}
      </Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  carte: { backgroundColor: couleurs.surface, borderColor: couleurs.bordure, borderWidth: 1, borderRadius: rayon.md, padding: espace.lg, gap: espace.sm, minHeight: 44 },
  appuyee: { opacity: 0.85 },
  entete: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline', gap: espace.md },
  numero: { color: couleurs.texte, fontSize: typo.corps, fontWeight: '800', flexShrink: 1 },
  montant: { color: couleurs.texte, fontSize: typo.corps, fontWeight: '700' },
  trajet: { color: couleurs.texte, fontSize: typo.corps },
  detail: { color: couleurs.texteSecondaire, fontSize: typo.petit },
});
