import { useLocalSearchParams, useRouter } from 'expo-router';

import { EcranSuivi } from '@/features/suivi/EcranSuivi';

/** Suivi public : accessible connecté OU non (hors des groupes protégés). Paramètre optionnel : ?numero=FM… */
export default function Suivi() {
  const router = useRouter();
  const { numero } = useLocalSearchParams<{ numero?: string | string[] }>();
  const initial = Array.isArray(numero) ? numero[0] : numero;

  return <EcranSuivi key={initial ?? 'saisie'} numeroInitial={initial} onRetour={() => (router.canGoBack() ? router.back() : router.replace('/'))} />;
}
