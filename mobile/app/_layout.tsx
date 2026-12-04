import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';

import { couleurs } from '@/theme';

export default function RootLayout() {
  return (
    <>
      <StatusBar style="light" />
      <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: couleurs.fond } }} />
    </>
  );
}
