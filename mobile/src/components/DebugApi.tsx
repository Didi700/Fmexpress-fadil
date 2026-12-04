import { useCallback, useEffect, useRef, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';

import { clientApi, estErreurLimite, ErreurIntrouvable, messageUtilisateur, enErreurApi, type ClientApi } from '@/api';
import { lireSuiviPublic } from '@/api/suivi';
import { useMeta } from '@/meta/MetaContext';
import { couleurs, espace, rayon, typo } from '@/theme';

import { Bouton } from './Bouton';

/**
 * ⚠ INDICATEUR DE DEBUG TEMPORAIRE (étape 3.2) — à retirer ensuite. Affiché uniquement en développement.
 * Il prouve la chaîne iPhone → Mac → API : libellés reçus de /meta/tarifs, erreur réseau, et réponse 429.
 */

const REQUETES_TEST_LIMITE = 21; // la limite du suivi public est de 20 requêtes par minute
const NUMERO_FICTIF = 'FM0000000000'; // répond toujours 404 : sans effet, mais compté par le limiteur

type ResultatLimite =
  | { type: 'attente'; envoyees: number }
  | { type: 'limite'; envoyees: number; attenteSecondes: number | null; message: string }
  | { type: 'aucune'; envoyees: number }
  | { type: 'echec'; genre: string; message: string };

export function DebugApi({ client }: { client?: ClientApi }) {
  const meta = useMeta();
  const [resultat, setResultat] = useState<ResultatLimite | null>(null);
  const [enCours, setEnCours] = useState(false);
  const [restant, setRestant] = useState<number | null>(null);
  const controleur = useRef<AbortController | null>(null);

  useEffect(() => () => controleur.current?.abort(), []);

  // Compte à rebours à partir de Retry-After.
  useEffect(() => {
    if (restant === null || restant <= 0) return undefined;

    const minuteur = setTimeout(() => setRestant((r) => (r === null ? null : r - 1)), 1000);

    return () => clearTimeout(minuteur);
  }, [restant]);

  const testerLimite = useCallback(async () => {
    controleur.current?.abort();
    controleur.current = new AbortController();
    const { signal } = controleur.current;

    setEnCours(true);
    setRestant(null);
    setResultat({ type: 'attente', envoyees: 0 });

    try {
      const api = client ?? clientApi();

      for (let i = 1; i <= REQUETES_TEST_LIMITE; i++) {
        setResultat({ type: 'attente', envoyees: i });

        try {
          await lireSuiviPublic(api, NUMERO_FICTIF, signal);
        } catch (e) {
          if (e instanceof ErreurIntrouvable) continue; // 404 attendu

          if (estErreurLimite(e)) {
            setResultat({ type: 'limite', envoyees: i, attenteSecondes: e.attenteSecondes, message: e.message });
            setRestant(e.attenteSecondes);

            return;
          }

          const erreur = enErreurApi(e);

          if (erreur.genre !== 'annulee') setResultat({ type: 'echec', genre: erreur.genre, message: erreur.message });

          return;
        }
      }

      setResultat({ type: 'aucune', envoyees: REQUETES_TEST_LIMITE });
    } catch (e) {
      const erreur = enErreurApi(e);

      setResultat({ type: 'echec', genre: erreur.genre, message: messageUtilisateur(erreur) });
    } finally {
      setEnCours(false);
    }
  }, [client]);

  const ref = meta.referentiels;

  return (
    <View style={styles.carte} testID="debug-api">
      <Text style={styles.titre}>Debug API (temporaire)</Text>

      {meta.statut === 'chargement' ? <Text style={styles.texte}>Chargement de /meta/tarifs…</Text> : null}

      {meta.statut === 'erreur' && meta.erreur ? (
        <View style={styles.bloc}>
          <Text style={styles.erreur} testID="debug-erreur">
            {meta.erreur.message}
          </Text>
          <Text style={styles.detail}>
            Type : {meta.erreur.genre}
            {meta.erreur.statut !== null ? ` · HTTP ${meta.erreur.statut}` : ''}
          </Text>
          <Bouton titre="Réessayer" onPress={meta.recharger} variante="contour" />
        </View>
      ) : null}

      {meta.statut === 'pret' && ref ? (
        <View style={styles.bloc} testID="debug-libelles">
          <Text style={styles.succes}>✓ Connexion à l'API réussie</Text>
          <Text style={styles.detail}>
            {ref.categories.length} catégories · {ref.modes.length} modes · {Object.keys(ref.statuts).length} statuts
          </Text>
          <Text style={styles.texte}>Marque : {ref.identite.slogan} — {ref.identite.sous_titre}</Text>
          <Text style={styles.texte}>Modes : {ref.modes.map((m) => `${m.label} (${m.delai})`).join(' · ')}</Text>
          <Text style={styles.texte}>Catégories : {ref.categories.slice(0, 4).map((c) => c.label).join(', ')}…</Text>
          <Text style={styles.texte}>Statuts : {Object.values(ref.statuts).slice(0, 4).join(', ')}…</Text>
          <Bouton titre="Recharger les libellés" onPress={meta.recharger} variante="contour" />
        </View>
      ) : null}

      <View style={styles.bloc}>
        <Bouton titre="Tester la limite (429)" onPress={testerLimite} chargement={enCours} variante="contour" />

        {resultat?.type === 'attente' ? <Text style={styles.detail}>Requête {resultat.envoyees}/{REQUETES_TEST_LIMITE}…</Text> : null}

        {resultat?.type === 'limite' ? (
          <View testID="debug-429">
            <Text style={styles.erreur}>429 reçu à la requête n°{resultat.envoyees}</Text>
            <Text style={styles.texte}>
              Retry-After : {resultat.attenteSecondes !== null ? `${resultat.attenteSecondes} s` : 'absent'}
              {restant !== null && resultat.attenteSecondes !== null
                ? restant > 0
                  ? ` · réessayez dans ${restant} s`
                  : ' · limite levée'
                : ''}
            </Text>
            <Text style={styles.detail}>{resultat.message}</Text>
          </View>
        ) : null}

        {resultat?.type === 'aucune' ? (
          <Text style={styles.detail}>Aucun 429 après {resultat.envoyees} requêtes (la minute précédente est peut-être écoulée).</Text>
        ) : null}

        {resultat?.type === 'echec' ? (
          <Text style={styles.erreur}>
            Échec ({resultat.genre}) : {resultat.message}
          </Text>
        ) : null}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  carte: {
    backgroundColor: couleurs.surface,
    borderColor: couleurs.accent,
    borderWidth: 2,
    borderRadius: rayon.md,
    padding: espace.lg,
    gap: espace.md,
  },
  titre: { color: couleurs.texte, fontSize: typo.corps, fontWeight: '700' },
  bloc: { gap: espace.sm },
  texte: { color: couleurs.texte, fontSize: typo.petit },
  detail: { color: couleurs.texteSecondaire, fontSize: typo.petit },
  succes: { color: couleurs.succes, fontSize: typo.corps, fontWeight: '700' },
  erreur: { color: couleurs.erreur, fontSize: typo.petit, fontWeight: '600' },
});
