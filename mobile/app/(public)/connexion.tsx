import { useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { StyleSheet, Text, View, type TextInputInstance } from 'react-native';

import { enErreurApi, estErreurLimite, estErreurValidation, MESSAGES } from '@/api';
import { useAuth } from '@/auth/AuthContext';
import { Bouton } from '@/components/Bouton';
import { ChampTexte } from '@/components/ChampTexte';
import { ConfigError } from '@/components/ConfigError';
import { EcranFormulaire } from '@/components/EcranFormulaire';
import { lireConfiguration } from '@/config/env';
import { repartirErreursServeur } from '@/features/auth/erreursServeur';
import { sansErreur, validerConnexion, type ErreursFormulaire } from '@/features/auth/validation';
import { useCompteARebours } from '@/hooks/useCompteARebours';
import { couleurs, espace, rayon, typo } from '@/theme';

const configuration = lireConfiguration();

const MOTIFS = { session_expiree: MESSAGES.session, compte_non_client: MESSAGES.compteNonClient } as const;

export default function Connexion() {
  const { connecter, motif, effacerMotif } = useAuth();
  const router = useRouter();

  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [erreurs, setErreurs] = useState<ErreursFormulaire>({});
  const [general, setGeneral] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);
  const attente = useCompteARebours();
  const champMotDePasse = useRef<TextInputInstance>(null);
  const monte = useRef(true);

  useEffect(() => () => void (monte.current = false), []);

  async function soumettre() {
    if (enCours || attente.actif) return;

    effacerMotif();
    setGeneral(null);

    const locales = validerConnexion({ email, password });
    setErreurs(locales);

    if (!sansErreur(locales)) return;

    setEnCours(true);

    try {
      await connecter({ email, password });
      // Succès : la garde de navigation remplace cet écran.
    } catch (e) {
      if (estErreurValidation(e)) {
        const { champs, autres } = repartirErreursServeur(e, ['email', 'password']);

        setErreurs(champs);
        setGeneral(autres.length > 0 ? autres.join(' ') : Object.keys(champs).length === 0 ? e.message : null);
      } else if (estErreurLimite(e)) {
        // Compte à rebours basé sur Retry-After ; sans cet en-tête, on affiche seulement le message du serveur.
        if (e.attenteSecondes !== null) attente.demarrer(e.attenteSecondes);
        else setGeneral(e.message);
      } else {
        setGeneral(enErreurApi(e).message);
      }
    } finally {
      if (monte.current) {
        setPassword(''); // le mot de passe n'est jamais conservé après l'envoi
        setEnCours(false);
      }
    }
  }

  return (
    <EcranFormulaire>
      <Text accessibilityRole="header" style={styles.titre}>
        Connexion
      </Text>

      {motif ? (
        <View accessibilityRole="alert" style={styles.info} testID="motif-deconnexion">
          <Text style={styles.infoTexte}>{MOTIFS[motif]}</Text>
        </View>
      ) : null}

      {configuration.ok ? (
        <>
          <ChampTexte
            label="Adresse e-mail"
            testID="champ-email"
            valeur={email}
            onChangeText={setEmail}
            erreur={erreurs.email}
            keyboardType="email-address"
            autoCapitalize="none"
            autoCorrect={false}
            autoComplete="email"
            textContentType="username"
            returnKeyType="next"
            onSubmitEditing={() => champMotDePasse.current?.focus()}
          />
          <ChampTexte
            label="Mot de passe"
            testID="champ-password"
            inputRef={champMotDePasse}
            valeur={password}
            onChangeText={setPassword}
            erreur={erreurs.password}
            secure
            autoCapitalize="none"
            autoComplete="current-password"
            textContentType="password"
            returnKeyType="go"
            onSubmitEditing={() => void soumettre()}
          />

          {general ? (
            <View accessibilityRole="alert" style={styles.erreur} testID="erreur-generale">
              <Text style={styles.erreurTexte}>{general}</Text>
            </View>
          ) : null}

          {attente.actif ? (
            <View accessibilityRole="alert" style={styles.erreur} testID="compte-a-rebours">
              <Text style={styles.erreurTexte}>Trop de tentatives de connexion. Veuillez patienter {attente.restant} s.</Text>
            </View>
          ) : null}

          <Bouton
            titre={attente.actif ? `Réessayer dans ${attente.restant} s` : 'Se connecter'}
            onPress={() => void soumettre()}
            chargement={enCours}
            desactive={attente.actif}
          />

          <Bouton titre="Créer un compte" onPress={() => router.push('/inscription')} variante="contour" />
          <Bouton titre="Suivre un colis sans compte" onPress={() => router.push('/suivi')} variante="contour" />
        </>
      ) : (
        <ConfigError raison={configuration.raison} />
      )}

    </EcranFormulaire>
  );
}

const styles = StyleSheet.create({
  titre: { color: couleurs.texte, fontSize: typo.titre - 4, fontWeight: '800' },
  info: { backgroundColor: couleurs.surface, borderColor: couleurs.primaire, borderWidth: 1, borderRadius: rayon.md, padding: espace.md },
  infoTexte: { color: couleurs.texte, fontSize: typo.corps },
  erreur: { backgroundColor: couleurs.erreurFond, borderColor: couleurs.erreur, borderWidth: 1, borderRadius: rayon.md, padding: espace.md },
  erreurTexte: { color: couleurs.erreur, fontSize: typo.corps },
});
