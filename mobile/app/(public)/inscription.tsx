import { useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { StyleSheet, Text, View, type TextInputInstance } from 'react-native';

import { enErreurApi, estErreurLimite, estErreurValidation } from '@/api';
import { useAuth } from '@/auth/AuthContext';
import { Bouton } from '@/components/Bouton';
import { ChampTexte } from '@/components/ChampTexte';
import { ConfigError } from '@/components/ConfigError';
import { EcranFormulaire } from '@/components/EcranFormulaire';
import { lireConfiguration } from '@/config/env';
import { repartirErreursServeur } from '@/features/auth/erreursServeur';
import { sansErreur, validerInscription, type ErreursFormulaire } from '@/features/auth/validation';
import { useCompteARebours } from '@/hooks/useCompteARebours';
import { couleurs, espace, rayon, typo } from '@/theme';

const configuration = lireConfiguration();

/** Champs du formulaire = noms de champs du serveur (clés littérales des erreurs 422). */
const CHAMPS = ['prenom', 'nom', 'email', 'telephone', 'password', 'password_confirmation'] as const;

export default function Inscription() {
  const { inscrire, effacerMotif } = useAuth();
  const router = useRouter();

  const [prenom, setPrenom] = useState('');
  const [nom, setNom] = useState('');
  const [email, setEmail] = useState('');
  const [telephone, setTelephone] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [erreurs, setErreurs] = useState<ErreursFormulaire>({});
  const [general, setGeneral] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);
  const attente = useCompteARebours();
  const monte = useRef(true);
  const refs = {
    nom: useRef<TextInputInstance>(null),
    email: useRef<TextInputInstance>(null),
    telephone: useRef<TextInputInstance>(null),
    password: useRef<TextInputInstance>(null),
    confirmation: useRef<TextInputInstance>(null),
  };

  useEffect(() => () => void (monte.current = false), []);

  async function soumettre() {
    if (enCours || attente.actif) return;

    effacerMotif();
    setGeneral(null);

    const saisie = { prenom, nom, email, telephone, password, confirmation };
    const locales = validerInscription(saisie);
    setErreurs(locales);

    if (!sansErreur(locales)) return;

    setEnCours(true);

    try {
      await inscrire(saisie);
    } catch (e) {
      if (estErreurValidation(e)) {
        const { champs, autres } = repartirErreursServeur(e, CHAMPS);

        setErreurs(champs);
        setGeneral(autres.length > 0 ? autres.join(' ') : Object.keys(champs).length === 0 ? e.message : null);
      } else if (estErreurLimite(e)) {
        if (e.attenteSecondes !== null) attente.demarrer(e.attenteSecondes);
        else setGeneral(e.message);
      } else {
        setGeneral(enErreurApi(e).message);
      }
    } finally {
      if (monte.current) {
        setPassword(''); // jamais conservés après l'envoi
        setConfirmation('');
        setEnCours(false);
      }
    }
  }

  return (
    <EcranFormulaire>
      <Text accessibilityRole="header" style={styles.titre}>
        Créer un compte
      </Text>

      {configuration.ok ? (
        <>
          <ChampTexte label="Prénom" testID="champ-prenom" valeur={prenom} onChangeText={setPrenom} erreur={erreurs.prenom} autoComplete="given-name" textContentType="givenName" returnKeyType="next" onSubmitEditing={() => refs.nom.current?.focus()} />
          <ChampTexte label="Nom" testID="champ-nom" inputRef={refs.nom} valeur={nom} onChangeText={setNom} erreur={erreurs.nom} autoComplete="family-name" textContentType="familyName" returnKeyType="next" onSubmitEditing={() => refs.email.current?.focus()} />
          <ChampTexte label="Adresse e-mail" testID="champ-email" inputRef={refs.email} valeur={email} onChangeText={setEmail} erreur={erreurs.email} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} autoComplete="email" textContentType="emailAddress" returnKeyType="next" onSubmitEditing={() => refs.telephone.current?.focus()} />
          <ChampTexte label="Téléphone (facultatif)" testID="champ-telephone" inputRef={refs.telephone} valeur={telephone} onChangeText={setTelephone} erreur={erreurs.telephone} keyboardType="phone-pad" autoComplete="tel" textContentType="telephoneNumber" maxLength={40} returnKeyType="next" onSubmitEditing={() => refs.password.current?.focus()} />
          <ChampTexte label="Mot de passe (8 caractères minimum)" testID="champ-password" inputRef={refs.password} valeur={password} onChangeText={setPassword} erreur={erreurs.password} secure autoCapitalize="none" autoComplete="new-password" textContentType="newPassword" returnKeyType="next" onSubmitEditing={() => refs.confirmation.current?.focus()} />
          <ChampTexte label="Confirmation du mot de passe" testID="champ-confirmation" inputRef={refs.confirmation} valeur={confirmation} onChangeText={setConfirmation} erreur={erreurs.password_confirmation} secure autoCapitalize="none" autoComplete="new-password" textContentType="newPassword" returnKeyType="go" onSubmitEditing={() => void soumettre()} />

          {general ? (
            <View accessibilityRole="alert" style={styles.erreur} testID="erreur-generale">
              <Text style={styles.erreurTexte}>{general}</Text>
            </View>
          ) : null}

          {attente.actif ? (
            <View accessibilityRole="alert" style={styles.erreur} testID="compte-a-rebours">
              <Text style={styles.erreurTexte}>Trop de demandes. Veuillez patienter {attente.restant} s.</Text>
            </View>
          ) : null}

          <Bouton
            titre={attente.actif ? `Réessayer dans ${attente.restant} s` : 'Créer mon compte'}
            onPress={() => void soumettre()}
            chargement={enCours}
            desactive={attente.actif}
          />
          <Bouton titre="J'ai déjà un compte" onPress={() => router.back()} variante="contour" />
        </>
      ) : (
        <ConfigError raison={configuration.raison} />
      )}
    </EcranFormulaire>
  );
}

const styles = StyleSheet.create({
  titre: { color: couleurs.texte, fontSize: typo.titre - 4, fontWeight: '800' },
  erreur: { backgroundColor: couleurs.erreurFond, borderColor: couleurs.erreur, borderWidth: 1, borderRadius: rayon.md, padding: espace.md },
  erreurTexte: { color: couleurs.erreur, fontSize: typo.corps },
});
