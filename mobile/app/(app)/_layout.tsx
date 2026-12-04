import { Stack } from 'expo-router';

import { couleurs } from '@/theme';

export default function LayoutConnecte() {
  return <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: couleurs.fond } }} />;
}
