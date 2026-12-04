import type { Role } from './referentiels';

/** UserResource. */
export interface User {
  id: number;
  prenom: string;
  nom: string;
  full_name: string;
  email: string;
  telephone: string | null;
  role: Role;
  created_at: string;
}

/** POST /auth/login et POST /auth/register. Le token n'est renvoyé QU'À CETTE OCCASION. */
export interface AuthPayload {
  token: string;
  token_type: 'Bearer';
  /** ISO 8601 ; null si les tokens n'expirent pas (30 jours par défaut côté serveur). */
  expires_at: string | null;
  user: User;
}
