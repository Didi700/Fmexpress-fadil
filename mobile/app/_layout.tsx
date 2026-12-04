import { StatusBar } from 'expo-status-bar';

import { AuthProvider } from '@/auth/AuthContext';
import { MetaProvider } from '@/meta/MetaContext';
import { Racine } from '@/navigation/Racine';

export default function RootLayout() {
  return (
    <MetaProvider>
      <AuthProvider>
        <StatusBar style="light" />
        <Racine />
      </AuthProvider>
    </MetaProvider>
  );
}
