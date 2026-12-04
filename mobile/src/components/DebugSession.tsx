import { useEffect, useRef, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';

import { clientApi, enErreurApi, type ClientApi } from '@/api';
import { couleurs, espace, rayon, typo } from '@/theme';

import { Bouton } from './Bouton';

/**
 * ⚠ DEBUG TEMPORAIRE (étape 3.3), à retirer avec DebugApi. Lance une requête AUTHENTIFIÉE (GET /dashboard) pour
 * éprouver sur l'iPhone la gestion du 401 et de l'expiration : si le token a été révoqué (ou a expiré), l'application
 * doit revenir d'elle-même à l'écran de connexion avec « Votre session a expiré ».
 */
export function DebugSession({ client }: { client?: ClientApi }) {
  const [resultat, setResultat] = useState<{ ok: boolean; texte: string } | null>(null);
  const [enCours, setEnCours] = useState(false);
  const monte = useRef(true);

  useEffect(() => () => void (monte.current = false), []);

  async function tester() {
    setEnCours(true);

    try {
      await (client ?? clientApi()).get('/dashboard');

      if (monte.current) setResultat({ ok: true, texte: '✓ Requête authentifiée acceptée (GET /dashboard).' });
    } catch (e) {
      const erreur = enErreurApi(e);

      if (monte.current) setResultat({ ok: false, texte: `Échec (${erreur.genre}) : ${erreur.message}` });
    } finally {
      if (monte.current) setEnCours(false);
    }
  }

  return (
    <View style={styles.carte} testID="debug-session">
      <Text style={styles.titre}>Debug session (temporaire)</Text>
      <Bouton titre="Tester une requête authentifiée" onPress={() => void tester()} chargement={enCours} variante="contour" />
      {resultat ? (
        <Text style={resultat.ok ? styles.succes : styles.erreur} testID="debug-session-resultat">
          {resultat.texte}
        </Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  carte: { backgroundColor: couleurs.surface, borderColor: couleurs.accent, borderWidth: 2, borderRadius: rayon.md, padding: espace.lg, gap: espace.md },
  titre: { color: couleurs.texte, fontSize: typo.corps, fontWeight: '700' },
  succes: { color: couleurs.succes, fontSize: typo.petit, fontWeight: '600' },
  erreur: { color: couleurs.erreur, fontSize: typo.petit, fontWeight: '600' },
});
