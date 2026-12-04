import { useCallback, useEffect, useRef, useState } from 'react';
import { StyleSheet, Text, View, type TextInputInstance } from 'react-native';

import type { SuiviPublic } from '@shared/suivi';

import { clientApi, enErreurApi, estErreurLimite, ErreurIntrouvable, type ClientApi } from '@/api';
import { lireSuiviPublic } from '@/api/suivi';
import { BadgeStatut } from '@/components/BadgeStatut';
import { BlocErreur } from '@/components/BlocErreur';
import { Bouton } from '@/components/Bouton';
import { ChampTexte } from '@/components/ChampTexte';
import { EcranFormulaire } from '@/components/EcranFormulaire';
import { FilSuivi } from '@/components/FilSuivi';
import { useCompteARebours } from '@/hooks/useCompteARebours';
import { formaterDate, formaterPoids } from '@/lib/format';
import { useMeta } from '@/meta/MetaContext';
import { couleurs, espace, rayon, typo } from '@/theme';

import { validerNumero } from './numero';

type Etat =
  | { type: 'repos' }
  | { type: 'chargement' }
  | { type: 'trouve'; suivi: SuiviPublic }
  | { type: 'introuvable'; message: string }
  | { type: 'erreur'; message: string };

interface Props {
  /** Numéro à rechercher dès l'ouverture (ex. depuis un envoi de l'accueil). */
  numeroInitial?: string;
  onRetour: () => void;
  client?: ClientApi;
}

function Ligne({ libelle, valeur, testID }: { libelle: string; valeur: string; testID?: string }) {
  return (
    <View style={styles.ligne} accessible accessibilityLabel={`${libelle} : ${valeur}`} testID={testID}>
      <Text style={styles.ligneLibelle}>{libelle}</Text>
      <Text style={styles.ligneValeur}>{valeur}</Text>
    </View>
  );
}

/**
 * Suivi public d'un colis par son numéro, sans compte (accessible connecté ou non). L'API ne renvoie jamais d'e-mail,
 * de téléphone ni d'adresse complète ; le nom du destinataire est affiché TEL QUE RENVOYÉ (déjà abrégé).
 */
export function EcranSuivi({ numeroInitial, onRetour, client }: Props) {
  const { referentiels } = useMeta();
  const [saisie, setSaisie] = useState(numeroInitial ?? '');
  const [erreurChamp, setErreurChamp] = useState<string | null>(null);
  const [etat, setEtat] = useState<Etat>({ type: 'repos' });
  const attente = useCompteARebours();
  const controleur = useRef<AbortController | null>(null);
  const champ = useRef<TextInputInstance>(null);
  // Lu à chaque appel (la fonction `rechercher` est mémorisée) : empêche de contourner le compte à rebours par la touche clavier.
  const bloque = useRef(false);
  bloque.current = attente.actif;

  const rechercher = useCallback(
    async (brut: string) => {
      if (bloque.current) return; // limite atteinte : aucune requête avant la fin du décompte

      const verification = validerNumero(brut);

      if (!verification.ok) {
        setErreurChamp(verification.message);

        return;
      }

      setErreurChamp(null);
      setSaisie(verification.numero); // montre la forme nettoyée qui est réellement envoyée

      controleur.current?.abort();
      controleur.current = new AbortController();
      const { signal } = controleur.current;

      setEtat({ type: 'chargement' });

      try {
        const suivi = await lireSuiviPublic(client ?? clientApi(), verification.numero, signal);

        if (!signal.aborted) setEtat({ type: 'trouve', suivi });
      } catch (e) {
        if (signal.aborted) return;

        if (e instanceof ErreurIntrouvable) {
          // 404 GÉNÉRIQUE : numéro mal formé et numéro inconnu sont indiscernables, on ne dit rien de plus.
          setEtat({ type: 'introuvable', message: e.message });
        } else if (estErreurLimite(e)) {
          if (e.attenteSecondes !== null) attente.demarrer(e.attenteSecondes);

          setEtat(e.attenteSecondes !== null ? { type: 'repos' } : { type: 'erreur', message: e.message });
        } else {
          setEtat({ type: 'erreur', message: enErreurApi(e).message });
        }
      }
    },
    [client],
  );

  // Recherche automatique si un numéro est fourni à l'ouverture ; annulation à la fermeture de l'écran.
  useEffect(() => {
    if (numeroInitial) void rechercher(numeroInitial);

    return () => controleur.current?.abort();
  }, []);

  const modeLibelle = (code: string) => referentiels?.modes.find((m) => m.code === code)?.label ?? code;
  const enCours = etat.type === 'chargement';

  return (
    <EcranFormulaire>
      <Bouton titre="← Retour" onPress={onRetour} variante="contour" />

      <Text accessibilityRole="header" style={styles.titre}>
        Suivre un colis
      </Text>
      <Text style={styles.aide}>Saisissez le numéro de suivi reçu à la création de l'envoi (ex. FM2026110001). Aucun compte n'est nécessaire.</Text>

      <ChampTexte
        label="Numéro de suivi"
        testID="champ-numero"
        inputRef={champ}
        valeur={saisie}
        onChangeText={setSaisie}
        erreur={erreurChamp ?? undefined}
        autoCapitalize="characters"
        autoCorrect={false}
        returnKeyType="search"
        onSubmitEditing={() => void rechercher(saisie)}
      />

      {attente.actif ? (
        <View accessibilityRole="alert" style={styles.limite} testID="compte-a-rebours">
          <Text style={styles.limiteTexte}>Trop de recherches. Veuillez patienter {attente.restant} s avant de réessayer.</Text>
        </View>
      ) : null}

      <Bouton
        titre={attente.actif ? `Réessayer dans ${attente.restant} s` : 'Rechercher'}
        onPress={() => void rechercher(saisie)}
        chargement={enCours}
        desactive={attente.actif}
      />

      {etat.type === 'introuvable' ? (
        <View style={styles.introuvable} accessibilityRole="alert" testID="suivi-introuvable">
          <Text style={styles.introuvableTitre}>{etat.message}</Text>
          <Text style={styles.aide}>Vérifiez le numéro saisi puis réessayez.</Text>
        </View>
      ) : null}

      {etat.type === 'erreur' ? <BlocErreur message={etat.message} onReessayer={() => void rechercher(saisie)} testID="suivi-erreur" /> : null}

      {etat.type === 'trouve' ? (
        <View style={styles.carte} testID="suivi-resultat">
          <Text style={styles.numero} accessibilityRole="header">
            {etat.suivi.numero_suivi}
          </Text>
          <BadgeStatut code={etat.suivi.statut} libelle={etat.suivi.statut_label} />

          <View style={styles.bloc}>
            <Ligne libelle="Trajet" valeur={`${etat.suivi.expediteur.ville} → ${etat.suivi.destinataire.ville}`} testID="suivi-trajet" />
            <Ligne libelle="Destinataire" valeur={etat.suivi.destinataire.nom} testID="suivi-destinataire" />
            <Ligne libelle="Mode de livraison" valeur={modeLibelle(etat.suivi.mode_livraison)} />
            <Ligne libelle="Poids" valeur={formaterPoids(etat.suivi.poids_kg)} />
            <Ligne libelle="Créé le" valeur={formaterDate(etat.suivi.created_at)} />
            <Ligne libelle="Dernière mise à jour" valeur={formaterDate(etat.suivi.updated_at)} />
          </View>

          <Text accessibilityRole="header" style={styles.section}>
            Contenu
          </Text>
          <View style={styles.bloc} testID="suivi-articles">
            {etat.suivi.articles.map((a, i) => (
              <Ligne key={`${a.categorie}-${i}`} libelle={a.categorie_label} valeur={`× ${a.quantite} · ${formaterPoids(a.poids_total)}`} />
            ))}
          </View>

          <Text accessibilityRole="header" style={styles.section}>
            Progression
          </Text>
          <FilSuivi etapes={etat.suivi.timeline} />
        </View>
      ) : null}
    </EcranFormulaire>
  );
}

const styles = StyleSheet.create({
  titre: { color: couleurs.texte, fontSize: typo.titre - 4, fontWeight: '800' },
  aide: { color: couleurs.texteSecondaire, fontSize: typo.petit },
  limite: { backgroundColor: couleurs.erreurFond, borderColor: couleurs.erreur, borderWidth: 1, borderRadius: rayon.md, padding: espace.md },
  limiteTexte: { color: couleurs.erreur, fontSize: typo.corps },
  introuvable: { backgroundColor: couleurs.surface, borderColor: couleurs.bordure, borderWidth: 1, borderRadius: rayon.md, padding: espace.lg, gap: espace.xs },
  introuvableTitre: { color: couleurs.texte, fontSize: typo.corps, fontWeight: '700' },
  carte: { backgroundColor: couleurs.surface, borderColor: couleurs.bordure, borderWidth: 1, borderRadius: rayon.md, padding: espace.lg, gap: espace.md },
  numero: { color: couleurs.texte, fontSize: typo.titre - 6, fontWeight: '800' },
  section: { color: couleurs.texte, fontSize: typo.corps + 1, fontWeight: '800', marginTop: espace.sm },
  bloc: { gap: espace.sm },
  ligne: { flexDirection: 'row', justifyContent: 'space-between', gap: espace.md },
  ligneLibelle: { color: couleurs.texteSecondaire, fontSize: typo.petit, flexShrink: 1 },
  ligneValeur: { color: couleurs.texte, fontSize: typo.petit, fontWeight: '600', flexShrink: 1, textAlign: 'right' },
});
