import { useRouter } from 'expo-router';
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { clientApi, type ClientApi } from '@/api';
import { lireDashboard } from '@/api/dashboard';
import { useAuth } from '@/auth/AuthContext';
import { BlocErreur } from '@/components/BlocErreur';
import { BrandHeader } from '@/components/BrandHeader';
import { Bouton } from '@/components/Bouton';
import { useRequete } from '@/hooks/useRequete';
import { formaterMontant } from '@/lib/format';
import { useMeta } from '@/meta/MetaContext';
import { couleurs, espace, rayon, typo } from '@/theme';

import { CarteEnvoi } from './CarteEnvoi';

function Statistique({ valeur, libelle, note, testID }: { valeur: string; libelle: string; note?: string; testID: string }) {
  return (
    <View style={styles.stat} accessible accessibilityLabel={`${libelle} : ${valeur}${note ? `, ${note}` : ''}`} testID={testID}>
      <Text style={styles.statValeur}>{valeur}</Text>
      <Text style={styles.statLibelle}>{libelle}</Text>
      {note ? <Text style={styles.statNote}>{note}</Text> : null}
    </View>
  );
}

/** Tableau de bord du client : statistiques et 10 derniers envois (GET /dashboard). Aucun calcul : tout vient du serveur. */
export function EcranAccueil({ client }: { client?: ClientApi }) {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const { identite, referentiels } = useMeta();
  const { utilisateur, deconnecter } = useAuth();
  const { statut, erreur, dernieres, recharger } = useRequete((signal) => lireDashboard(client ?? clientApi(), signal), [client]);

  const modeLibelle = (code: string) => referentiels?.modes.find((m) => m.code === code)?.label ?? code;
  const actualisation = statut === 'chargement' && dernieres !== null;

  return (
    <View style={styles.page}>
      <BrandHeader topInset={insets.top} identite={identite} />

      <ScrollView
        testID="accueil-defilement"
        contentContainerStyle={[styles.contenu, { paddingBottom: insets.bottom + espace.xl }]}
        refreshControl={<RefreshControl refreshing={actualisation} onRefresh={recharger} tintColor={couleurs.primaire} />}
      >
        <Text accessibilityRole="header" style={styles.titre} testID="accueil-titre">
          Bonjour {utilisateur?.prenom} 👋
        </Text>

        <Bouton titre="Suivre un colis par son numéro" onPress={() => router.push('/suivi')} variante="contour" />

        {dernieres === null && statut === 'chargement' ? (
          <View style={styles.chargement} accessibilityLiveRegion="polite" testID="accueil-chargement">
            <ActivityIndicator size="large" color={couleurs.primaire} />
            <Text style={styles.detail}>Chargement de votre tableau de bord…</Text>
          </View>
        ) : null}

        {dernieres === null && statut === 'erreur' && erreur ? <BlocErreur titre="Impossible de charger votre tableau de bord" message={erreur.message} onReessayer={recharger} testID="accueil-erreur" /> : null}

        {dernieres !== null ? (
          <>
            {/* Actualisation échouée : on garde ce qui est affiché et on le dit. */}
            {statut === 'erreur' && erreur ? <BlocErreur titre="Actualisation impossible" message={`${erreur.message} Les données affichées peuvent ne pas être à jour.`} onReessayer={recharger} testID="accueil-erreur-actualisation" /> : null}

            <View style={styles.grille} testID="accueil-stats">
              <Statistique testID="stat-total" valeur={String(dernieres.stats.total_envois)} libelle="Envois" />
              <Statistique testID="stat-en-cours" valeur={String(dernieres.stats.en_cours)} libelle="En cours" />
              <Statistique testID="stat-livres" valeur={String(dernieres.stats.livres)} libelle="Livrés" />
              <Statistique testID="stat-depense" valeur={formaterMontant(dernieres.stats.total_depense)} libelle="Dépensé" note="hors envois annulés" />
            </View>

            <Text accessibilityRole="header" style={styles.section}>
              Mes derniers envois
            </Text>

            {dernieres.derniers_envois.length === 0 ? (
              <View style={styles.vide} testID="accueil-vide">
                <Text style={styles.texte}>Vous n'avez pas encore d'envoi.</Text>
                <Text style={styles.detail}>Vos envois apparaîtront ici dès leur création.</Text>
              </View>
            ) : (
              dernieres.derniers_envois.map((envoi) => (
                <CarteEnvoi key={envoi.id} envoi={envoi} modeLibelle={modeLibelle(envoi.mode_livraison)} onOuvrir={(numero) => router.push({ pathname: '/suivi', params: { numero } })} />
              ))
            )}
          </>
        ) : null}

        <Bouton titre="Se déconnecter" onPress={() => void deconnecter()} variante="contour" />
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.fond },
  contenu: { padding: espace.xl, gap: espace.lg },
  titre: { color: couleurs.texte, fontSize: typo.titre - 6, fontWeight: '800' },
  section: { color: couleurs.texte, fontSize: typo.corps + 2, fontWeight: '800', marginTop: espace.sm },
  chargement: { alignItems: 'center', gap: espace.md, paddingVertical: espace.xl },
  grille: { flexDirection: 'row', flexWrap: 'wrap', gap: espace.md },
  stat: { flexGrow: 1, flexBasis: '45%', backgroundColor: couleurs.surface, borderColor: couleurs.bordure, borderWidth: 1, borderRadius: rayon.md, padding: espace.lg, gap: espace.xs },
  statValeur: { color: couleurs.primaire, fontSize: typo.titre - 4, fontWeight: '800' },
  statLibelle: { color: couleurs.texte, fontSize: typo.petit, fontWeight: '600' },
  statNote: { color: couleurs.texteSecondaire, fontSize: 11 },
  vide: { backgroundColor: couleurs.surface, borderColor: couleurs.bordure, borderWidth: 1, borderRadius: rayon.md, padding: espace.xl, gap: espace.xs, alignItems: 'center' },
  texte: { color: couleurs.texte, fontSize: typo.corps },
  detail: { color: couleurs.texteSecondaire, fontSize: typo.petit },
});
