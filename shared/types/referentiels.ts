/**
 * Codes métier de l'API. Les LIBELLÉS français viennent de GET /meta/tarifs (ou des champs *_label) :
 * ne pas les recopier dans l'application. Un code inconnu (nouvelle valeur côté serveur) doit
 * toujours avoir un affichage de repli.
 */

export type Role = 'CLIENT' | 'ADMIN' | 'SUPER_ADMIN';

export type StatutEnvoi =
  | 'EN_ATTENTE_CONFIRMATION'
  | 'CONFIRMEE'
  | 'RECUPERE'
  | 'EN_PREPARATION'
  | 'EN_TRANSIT'
  | 'ARRIVE_BENIN'
  | 'EN_LIVRAISON'
  | 'LIVRE'
  | 'ANNULEE';

export type StatutPaiement = 'EN_ATTENTE' | 'PAYE' | 'REMBOURSE';

export type ModeLivraison = 'EXPRESS' | 'URGENTE';

export type CategorieProduit =
  | 'TELEPHONE'
  | 'MONTRE'
  | 'ECOUTEURS'
  | 'APPAREIL_PHOTO'
  | 'ORDINATEUR_PORTABLE'
  | 'ORDINATEUR_BUREAU'
  | 'CONSOLE_JEU'
  | 'STANDARD'
  | 'DOCUMENT';
