import { render } from '@testing-library/react-native';
import type { ReactElement } from 'react';
import { Text } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { AuthProvider, useAuth, type ValeurAuth } from '@/auth/AuthContext';
import { MetaProvider } from '@/meta/MetaContext';

import { StockageMemoire, clientDeTest, fauxServeur, fixture, succes } from './authTest';

export const MAINTENANT = Date.UTC(2026, 11, 4, 12, 0, 0);

export let auth!: ValeurAuth;

export function SondeAuth() {
  auth = useAuth();

  return <Text testID="statut-auth">{auth.statut}</Text>;
}

/** Monte un écran dans de vrais fournisseurs (Meta, Auth), un faux serveur et un faux Keychain. */
export async function monterEcran(ecran: ReactElement, routes: Parameters<typeof fauxServeur>[0], stockage = new StockageMemoire()) {
  const serveur = fauxServeur({ 'GET /meta/tarifs': succes(fixture('meta-tarifs').data), ...routes });
  const client = clientDeTest(serveur.fetchImpl);

  const rendu = await render(
    <SafeAreaProvider initialMetrics={{ frame: { x: 0, y: 0, width: 390, height: 844 }, insets: { top: 47, left: 0, right: 0, bottom: 34 } }}>
      <MetaProvider client={client}>
        <AuthProvider client={client} stockage={stockage} maintenant={() => MAINTENANT}>
          <SondeAuth />
          {ecran}
        </AuthProvider>
      </MetaProvider>
    </SafeAreaProvider>,
  );

  return { ...rendu, serveur, stockage, client };
}
