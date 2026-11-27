# pismile Paiement : guide pour votre boutique WooCommerce

Avec ce plugin, vos clients paient leurs commandes avec leur alias PI-SPI, depuis leur banque ou leur mobile money.

Comptez 15 minutes. Vous n'avez pas besoin de savoir coder.

---

## Ce qu'il vous faut

- Une boutique WooCommerce en **franc CFA (XOF)**. Pour le vérifier : **WooCommerce › Réglages › Général › Devise**.
- Un compte sur [pismile.com](https://pismile.com), avec le module **Encaissement** activé et une application.
- L'adresse de votre boutique vérifiée dans la console pismile : **Domaines**.

---

## Étape 1 : installer le plugin

1. Téléchargez le fichier **pismile-paiement.zip**.
2. Dans WordPress, ouvrez **Extensions › Ajouter**.
3. Cliquez sur **Téléverser une extension**, choisissez le fichier, puis **Installer maintenant**.
4. Cliquez sur **Activer**.

---

## Étape 2 : coller vos identifiants

1. Dans la console pismile, ouvrez **Applications**, puis votre application. Copiez le **Client ID** et le **secret** avec les boutons « Copier ».
2. Dans WordPress, ouvrez **WooCommerce › Réglages › Paiements**, puis **pismile**.
3. Cochez **Activer**.
4. Collez le **Client ID** et le **Secret client**.
5. Cliquez sur **Enregistrer les modifications**.
6. Cliquez sur **Tester la connexion avec pismile**. Le message « Connexion avec pismile réussie » doit s'afficher.

Si vous utilisez aussi le plugin **pismile Connexion**, utilisez la même application pour les deux.

---

## Étape 3 : brancher le webhook

Le webhook permet à pismile de prévenir votre boutique quand un client a payé, même s'il a fermé sa page.

1. Dans les réglages pismile de WooCommerce, une adresse s'affiche en haut de la page, sous **Adresse du webhook**. Elle ressemble à :
   `https://votre-boutique.com/wp-json/pismile-paiement/v1/webhook`
   Copiez-la.
2. Dans la console pismile, ouvrez votre application, puis **Paiements**, puis la section **Être prévenu (webhook)**.
3. Collez l'adresse et enregistrez.
4. Copiez le **secret du webhook** qui s'affiche (bouton « Copier »).
5. Dans WooCommerce, collez-le dans **Secret du webhook**, puis enregistrez.
6. Dans la console pismile, cliquez sur **Envoyer un test**. Le résultat doit être « Livré ».

---

## Étape 4 : tester une commande

1. Ouvrez votre boutique dans une **fenêtre privée**.
2. Ajoutez un produit au panier, puis passez la commande.
3. Choisissez **Payer avec Alias PI-SPI**.
4. Sur la page pismile, payez avec un alias de test.
5. Vous revenez sur la page « Commande reçue ».
6. Dans **WooCommerce › Commandes**, la commande est « En cours ».

---

## Passer aux vrais paiements

Le mode test n'accepte que des alias de test. Pour les vrais paiements :

1. Dans la console pismile, faites vérifier votre compte (**Vérification**).
2. Créez une application de **production**.
3. Recommencez les étapes 2 et 3 avec les identifiants de production.

---

## Ce qui se passe pour chaque commande

| Ce que vous voyez | Ce que ça veut dire |
|---|---|
| **En attente de paiement** | Le client est sur la page pismile, ou il l'a quittée sans payer. |
| **En cours** | Le paiement est confirmé. Vous pouvez préparer la commande. |
| **Échouée** | La page de paiement a expiré (30 minutes) sans paiement. Le client peut réessayer depuis son compte. |
| **En attente** avec une note « paiement partiel » | Le client a payé une partie seulement. Contactez-le pour compléter ou rembourser. |
| **Annulée** | Le client a annulé sur la page pismile. |

Chaque étape est notée dans l'historique de la commande.

---

## Les remboursements

Ils ne se font pas encore depuis WooCommerce. Remboursez le client directement, puis notez-le dans la commande.

---

## En cas de problème

| Problème | Que faire |
|---|---|
| « Payer avec Alias PI-SPI » n'apparaît pas | Vérifiez que **Activer** est coché, que les identifiants sont collés et que la boutique est en franc CFA (XOF). |
| « Client ID ou secret incorrect » | Recopiez les deux depuis la console pismile. |
| « Le paiement par alias n'est pas disponible pour cette commande » | Ouvrez **WooCommerce › État › Journaux**, fichier **pismile-paiement** : la raison y est écrite. La plus fréquente : le domaine de la boutique n'est pas vérifié dans la console pismile. |
| La commande reste « En attente » après le paiement | Vérifiez le webhook (étape 3). Dans la console pismile, **Derniers envois** montre si les messages arrivent. |

Besoin d'aide : WhatsApp +228 78 90 15 79, ou service@venach.com.
