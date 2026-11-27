=== pismile Paiement pour WooCommerce ===
Contributors: venach
Tags: woocommerce, paiement, pi-spi, mobile money, uemoa
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Vos clients paient leurs commandes avec leur alias PI-SPI, depuis leur banque ou leur mobile money.

== Description ==

Ajoute le moyen de paiement « Payer avec Alias PI-SPI » à votre boutique WooCommerce.

* Le client choisit « Payer avec Alias PI-SPI » et valide le paiement dans l'application de sa banque ou de son mobile money.
* Il revient sur votre boutique. La commande passe « En cours » une fois le paiement confirmé par pismile.
* Si le client ferme sa page avant de revenir, pismile prévient quand même votre boutique (webhook).

Fonctionne avec la page de paiement classique et la page de paiement en blocs. Boutique en franc CFA (XOF) uniquement.

Ce plugin utilise le service pismile (https://pismile.com) : il envoie à pismile le montant, le numéro et l'adresse de retour de chaque commande payée par ce moyen. Conditions : https://pismile.com/conditions

== Installation ==

1. Extensions › Ajouter › Téléverser une extension : choisissez pismile-paiement.zip, puis Activer.
2. WooCommerce › Réglages › Paiements › pismile : collez votre Client ID et votre secret.
3. Copiez l'adresse du webhook dans la console pismile, puis collez le secret du webhook.

Le guide pas à pas est fourni avec le plugin (docs/utilisateur.md) et sur https://pismile.com/docs

== Frequently Asked Questions ==

= Quels sont les prérequis ? =

Un compte pismile avec le module Encaissement, et le domaine de votre boutique vérifié dans la console pismile (Domaines).

= Les remboursements sont-ils possibles depuis WooCommerce ? =

Pas encore. Remboursez le client directement, puis notez-le dans la commande.

== Changelog ==

= 1.0.0 =
* Première version.
