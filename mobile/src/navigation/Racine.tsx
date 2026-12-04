import { Stack } from 'expo-router';

import { useAuth } from '@/auth/AuthContext';
import { EcranChargement, EcranVerificationImpossible } from '@/components/EcransAttente';
import { couleurs } from '@/theme';

/**
 * Navigation à deux espaces, protégée par l'état d'authentification :
 *  - (app)    : écrans connectés, accessibles UNIQUEMENT si la session est validée ;
 *  - (public) : connexion et inscription, accessibles UNIQUEMENT si on n'est pas connecté ;
 *  - suivi    : suivi public d'un colis, accessible dans les deux cas (aucune donnée privée).
 * Tant que la session n'est pas vérifiée (démarrage), aucun écran métier n'est monté.
 */
export function Racine() {
  const { statut } = useAuth();

  if (statut === 'initialisation') return <EcranChargement />;
  if (statut === 'verification_impossible') return <EcranVerificationImpossible />;

  return (
    <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: couleurs.fond } }}>
      <Stack.Protected guard={statut === 'connecte'}>
        <Stack.Screen name="(app)" />
      </Stack.Protected>
      <Stack.Protected guard={statut === 'deconnecte'}>
        <Stack.Screen name="(public)" />
      </Stack.Protected>
      {/* Suivi public par numéro : accessible connecté OU non (volontairement hors des groupes protégés). */}
      <Stack.Screen name="suivi" />
    </Stack>
  );
}
