/// <reference types="expo/types" />

// Variables d'environnement lues par l'application (inlinées dans le bundle : jamais de secret ici).
declare namespace NodeJS {
  interface ProcessEnv {
    /** URL de base de l'API, ex. http://192.168.1.19:8000/api/v1 (HTTPS obligatoire en production). */
    EXPO_PUBLIC_API_URL?: string;
  }
}
