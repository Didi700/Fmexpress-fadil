import { Stack } from 'expo-router';

import { couleurs } from '@/theme';

export default function LayoutPublic() {
  return <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: couleurs.fond } }} />;
}
