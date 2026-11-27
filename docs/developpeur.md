# pismile Paiement : notes pour les développeurs

Ce document s'adresse aux développeurs qui installent le plugin chez un client ou qui veulent l'adapter. Le guide pour le propriétaire de la boutique est dans [utilisateur.md](utilisateur.md).

## Fonctionnement

Le plugin utilise les **pages de paiement** pismile (`/api/v1/sessions-paiement`).

1. Au paiement, `process_payment()` crée une page avec `POST /api/v1/sessions-paiement` : montant, référence, motif, adresse de retour (« Commande reçue ») et adresse d'annulation. Le client est redirigé vers l'`url` renvoyée.
2. Au retour (`?pismile_session=…&statut=…`), le plugin **relit la page** avec `GET /api/v1/sessions-paiement/{id}` avant d'afficher « Commande reçue ». Le paramètre `statut` de l'adresse n'est jamais utilisé seul.
3. Le webhook (`session.payee`, `session.expiree`) déclenche la même relecture. Ça couvre le client qui ferme sa page avant de revenir.

Authentification : HTTP Basic `client_id:secret`, de serveur à serveur.

### Références et idempotence

Référence envoyée : `wc-{id de commande}-{montant}`, puis `-2`, `-3`… pour les essais suivants.

- Une même référence renvoie toujours la même page (réponse 200) : un double clic ou une erreur réseau ne crée jamais un second paiement.
- Si la page existante est expirée ou annulée, le plugin passe à l'essai suivant.
- Si le total de la commande change, le montant change, donc la référence aussi.

### États appliqués à la commande

| Page pismile | Commande WooCommerce |
|---|---|
| `PAYEE`, montant égal au total | `payment_complete()` → « En cours » (ou « Terminée » pour les produits virtuels) |
| `PAYEE`, montant différent | « En attente », avec une note à vérifier |
| `EXPIREE`, `montantPaye` > 0 | « En attente », avec une note de paiement partiel |
| `EXPIREE`, rien payé | « Échouée » (si la commande était « En attente de paiement ») |
| `ANNULEE` | Note seulement |

L'application est idempotente : on peut l'appeler plusieurs fois (retour, webhook, nouvel envoi du webhook) sans doublon de notes ni de changement d'état.

Métadonnées de commande : `_pismile_session_id`, `_pismile_reference`, `_pismile_statut`, `_pismile_essai`. Le plugin est compatible HPOS.

## Webhook

```
POST https://votre-boutique.com/wp-json/pismile-paiement/v1/webhook
```

- Signature vérifiée : en-tête `Pismile-Signature: t=…,v1=…`, `HMAC-SHA256(secret, t + "." + corps brut)`, comparaison à temps constant, 5 minutes de tolérance. Si elle est invalide, la réponse est 401.
- Le contenu du message ne suffit pas : la page est relue chez pismile avant d'être appliquée.
- Événement `test` : 200. Commande inconnue ou ancienne page : 200, pour que pismile arrête les envois. Les deux cas sont écrits dans le journal.

Si un plugin de sécurité bloque l'API REST de WordPress, autorisez ce chemin.

## Les secrets

| Secret | Variable d'environnement | Sinon |
|---|---|---|
| Secret client | `PISMILE_CLIENT_SECRET` | Champ des réglages |
| Secret du webhook | `PISMILE_WEBHOOK_SECRET` | Champ des réglages |

La variable d'environnement est lue en premier (`getenv()`, puis `$_SERVER`). Les champs des réglages ne réaffichent jamais la valeur. Un champ laissé vide garde l'ancienne valeur.

`PISMILE_CLIENT_SECRET` est aussi lu par le plugin pismile Connexion : les deux plugins doivent utiliser la même application pismile.

Exemple avec PHP-FPM :

```ini
env[PISMILE_CLIENT_SECRET] = "…"
env[PISMILE_WEBHOOK_SECRET] = "…"
```

## Prérequis côté pismile

- Le module Encaissement doit être actif. Sinon : `403 module_encaissement_requis`.
- Le domaine de la boutique doit être vérifié (console › Domaines). Sinon : `400 retour_domaine_non_verifie`. En mode test, `http://localhost` est accepté.
- Les vrais paiements demandent une organisation vérifiée et une application de production.

La devise de la boutique doit être `XOF`. Sinon, le moyen de paiement est masqué. Les montants sont arrondis à l'entier.

## Hooks

| Filtre | Paramètres | Usage |
|---|---|---|
| `pismile_paiement_motif` | `string $motif, WC_Order $order` | Texte affiché au client dans sa banque (100 caractères au plus, sans émoji). |
| `pismile_paiement_session_body` | `array $body, WC_Order $order` | Corps envoyé à `POST /api/v1/sessions-paiement`. |

Exemple :

```php
add_filter('pismile_paiement_motif', function ($motif, WC_Order $order) {
    return 'Boutique Awa - commande ' . $order->get_order_number();
}, 10, 2);
```

## Journal

**WooCommerce › État › Journaux**, source `pismile-paiement`. Chaque refus de pismile y est écrit avec son code (`retour_domaine_non_verifie`, `authentification`…). Le secret n'y apparaît jamais.

## Limites de la version 1.0

- Pas de remboursement depuis WooCommerce : l'API pismile n'a pas encore de route pour ça.
- Pas d'abonnements (WooCommerce Subscriptions).

## Construire le zip

```bash
./build.sh   # → dist/pismile-paiement.zip
```

Référence de l'API : https://pismile.com/docs/reference/api-rest
