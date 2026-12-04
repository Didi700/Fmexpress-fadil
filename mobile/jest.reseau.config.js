/**
 * Configuration Jest réservée aux tests d'intégration réseau (__tests__/reseau) : environnement Node pur et vrai
 * `fetch`. Le preset jest-expo n'est volontairement PAS utilisé : il remplace `fetch` par une doublure native.
 */
module.exports = {
  rootDir: __dirname,
  testEnvironment: 'node',
  testMatch: ['<rootDir>/__tests__/reseau/**/*.test.ts'],
  transform: { '\\.[jt]sx?$': ['babel-jest', { presets: ['babel-preset-expo'] }] },
  moduleNameMapper: {
    '^@/(.*)$': '<rootDir>/src/$1',
    '^@shared/(.*)$': '<rootDir>/../shared/types/$1',
  },
  modulePaths: ['<rootDir>/node_modules'],
};
