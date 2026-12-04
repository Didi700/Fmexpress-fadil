import { repartirErreursServeur } from '@/features/auth/erreursServeur';
import {
  construireConnexion,
  construireInscription,
  normaliserEmail,
  sansErreur,
  validerConnexion,
  validerInscription,
  type SaisieInscription,
} from '@/features/auth/validation';

import { ErreurValidation } from '@/api';

const saisieValide: SaisieInscription = {
  prenom: 'Awa',
  nom: 'Dossou',
  email: 'awa@example.com',
  telephone: '0600000000',
  password: 'unmotdepasse1',
  confirmation: 'unmotdepasse1',
};

describe('validation de la connexion', () => {
  it('accepte une saisie correcte', () => {
    expect(sansErreur(validerConnexion({ email: 'awa@example.com', password: 'x' }))).toBe(true);
  });

  it('refuse un e-mail vide, invalide ou trop long, et un mot de passe vide', () => {
    expect(validerConnexion({ email: '', password: '' })).toEqual({
      email: "L'adresse e-mail est obligatoire.",
      password: 'Le mot de passe est obligatoire.',
    });
    expect(validerConnexion({ email: 'pas-un-email', password: 'x' }).email).toBe("L'adresse e-mail n'est pas valide.");
    expect(validerConnexion({ email: 'a@b', password: 'x' }).email).toBe("L'adresse e-mail n'est pas valide.");
    expect(validerConnexion({ email: `${'a'.repeat(251)}@b.fr`, password: 'x' }).email).toContain('255 caractères');
    expect(validerConnexion({ email: `${'a'.repeat(250)}@b.fr`, password: 'x' }).email).toBeUndefined(); // 255 : limite incluse
    expect(validerConnexion({ email: 'a@b.fr', password: 'x'.repeat(256) }).password).toContain('255 caractères');
  });

  it("l'e-mail est normalisé (espaces et majuscules) comme le fait le serveur", () => {
    expect(normaliserEmail('  Awa@Example.COM ')).toBe('awa@example.com');
    expect(sansErreur(validerConnexion({ email: '  Awa@Example.COM ', password: 'x' }))).toBe(true);
  });

  it('construit le corps de la requête avec le nom d\'appareil', () => {
    expect(construireConnexion({ email: ' Awa@Example.com', password: 'secret' }, 'ios-abcd1234')).toEqual({
      email: 'awa@example.com',
      password: 'secret',
      device_name: 'ios-abcd1234',
    });
  });
});

describe("validation de l'inscription (mêmes règles que le serveur)", () => {
  it('accepte une saisie correcte, avec ou sans téléphone', () => {
    expect(sansErreur(validerInscription(saisieValide))).toBe(true);
    expect(sansErreur(validerInscription({ ...saisieValide, telephone: '' }))).toBe(true);
  });

  it('champs obligatoires, en français', () => {
    const e = validerInscription({ prenom: ' ', nom: '', email: '', telephone: '', password: '', confirmation: '' });

    expect(e).toMatchObject({
      prenom: 'Le prénom est obligatoire.',
      nom: 'Le nom est obligatoire.',
      email: "L'adresse e-mail est obligatoire.",
      password: 'Le mot de passe est obligatoire.',
    });
  });

  it('mot de passe : 8 caractères minimum (décision du projet)', () => {
    expect(validerInscription({ ...saisieValide, password: '1234567', confirmation: '1234567' }).password).toBe('Le mot de passe doit contenir au moins 8 caractères.');
    expect(validerInscription({ ...saisieValide, password: '12345678', confirmation: '12345678' }).password).toBeUndefined();
  });

  it('la confirmation doit correspondre (erreur sous le champ de confirmation)', () => {
    const e = validerInscription({ ...saisieValide, confirmation: 'autre-chose' });

    expect(e.password_confirmation).toBe('La confirmation du mot de passe ne correspond pas.');
    expect(e.password).toBeUndefined();
  });

  it('longueurs maximales (255, téléphone 20)', () => {
    expect(validerInscription({ ...saisieValide, prenom: 'a'.repeat(256) }).prenom).toContain('255');
    expect(validerInscription({ ...saisieValide, telephone: '1'.repeat(21) }).telephone).toContain('20 caractères');
    expect(validerInscription({ ...saisieValide, telephone: '1'.repeat(20) }).telephone).toBeUndefined();
  });

  it("construit le corps : champs nettoyés, téléphone omis s'il est vide, mot de passe et confirmation transmis", () => {
    const corps = construireInscription({ ...saisieValide, prenom: ' Awa ', email: ' AWA@Example.com ', telephone: '  ' }, 'ios-abcd1234');

    expect(corps).toEqual({
      prenom: 'Awa',
      nom: 'Dossou',
      email: 'awa@example.com',
      password: 'unmotdepasse1',
      password_confirmation: 'unmotdepasse1',
      device_name: 'ios-abcd1234',
    });
    expect(corps).not.toHaveProperty('telephone');
  });

  it("ne confond pas role/admin : aucun champ « role » n'est jamais envoyé", () => {
    expect(Object.keys(construireInscription(saisieValide, 'ios-abcd1234'))).not.toContain('role');
  });
});

describe('répartition des erreurs 422 : clés lues telles quelles', () => {
  it('place chaque message sous son champ (clé littérale) et garde les autres pour un message général', () => {
    const erreur = new ErreurValidation({
      email: ['Cette adresse e-mail est déjà utilisée.'],
      password: ['Le mot de passe doit contenir au moins 8 caractères.'],
      device_name: ['Le champ nom de l\'appareil ne doit pas dépasser 100 caractères.'],
      'articles.0.poids': ['Message d\'une clé à points inattendue ici.'],
    });
    const { champs, autres } = repartirErreursServeur(erreur, ['email', 'password', 'prenom']);

    expect(champs).toEqual({
      email: 'Cette adresse e-mail est déjà utilisée.',
      password: 'Le mot de passe doit contenir au moins 8 caractères.',
    });
    // Rien n'est perdu : tout message sans champ correspondant reste visible.
    expect(autres).toEqual(["Le champ nom de l'appareil ne doit pas dépasser 100 caractères.", "Message d'une clé à points inattendue ici."]);
  });

  it("une clé à points n'est JAMAIS interprétée comme un chemin vers un champ du formulaire", () => {
    const erreur = new ErreurValidation({ 'email.0': ['piège'], 'password.confirmed': ['autre piège'] });
    const { champs, autres } = repartirErreursServeur(erreur, ['email', 'password']);

    expect(champs).toEqual({});
    expect(autres).toEqual(['piège', 'autre piège']);
  });
});
