import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';

import { MetaProvider } from '@/meta/MetaContext';
import { couleurs } from '@/theme';

export default function RootLayout() {
  return (
    <MetaProvider>
      <StatusBar style="light" />
      <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: couleurs.fond } }} />
    </MetaProvider>
  );
}
