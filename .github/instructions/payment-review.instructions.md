---
applyTo: "src/Entity/{Payment,Review}.php"
---

# Instructions de revue de code - Paiements et avis

## 1. Payment

### Rôle métier

Un paiement est associé à une réservation. Il représente le règlement du montant dû par le passager.

Les modes de paiement sont définis par `PaymentMethod` :
- Espèces (`cash`)
- Carte (`card`)

Les statuts sont définis par `PaymentStatus`

### Création d'un paiement

Lors de la création :
- Seul le passager de la réservation peut créer le paiement
- Le client fournit uniquement la réservation et le mode de paiement
- Le montant est repris du montant total de la réservation
- La devise est fixée à `EUR`
- Le statut initial est `PENDING`
- Un seul paiement actif (`PENDING` ou `SUCCEEDED`) est autorisé par réservation

Le montant, la devise et le statut initial sont déterminés côté serveur. Le client ne doit pas pouvoir les imposer

La création et les contrôles métier relèvent de `PaymentProcessor`

### Transitions de statut

Seul le statut est modifiable lors d'un PATCH

Les transitions autorisées sont :

| Transition | Autorisation |
|---|---|
| `PENDING` → `CANCELLED` | Passager concerné ou administrateur |
| `PENDING` → `SUCCEEDED` | Conducteur pour un paiement en espèces ; administrateur pour tous les modes |
| `PENDING` → `FAILED` | Conducteur pour un paiement en espèces ; administrateur pour tous les modes |
| `SUCCEEDED` → `REFUNDED` | Administrateur |

Toute transition non prévue doit être refusée

Vérifier que :
- L'utilisateur possède bien le rôle requis pour la transition
- Le paiement concerne la réservation attendue
- Le mode de paiement est pris en compte dans les autorisations
- Une transition impossible ne modifie aucune donnée
- Les informations associées à la confirmation sont cohérentes

Ne pas considérer un setter public comme une autorisation de changer librement le statut.

### Paiement en espèces

Le conducteur peut confirmer ou signaler l'échec du paiement en espèces.

Les informations de confirmation doivent rester cohérentes :
- `confirmedBy` identifie l'utilisateur ayant confirmé le paiement
- `paidAt` représente la date du paiement effectif

Ne pas attribuer automatiquement ces informations à un utilisateur non autorisé

### Paiement par carte

Aucun prestataire de paiement externe n'est actuellement intégré.

Un administrateur joue provisoirement le rôle du futur webhook pour faire évoluer le statut du paiement par carte

`providerTransactionId` est prévu pour stocker la référence de transaction fournie ultérieurement par le prestataire.

Ne pas inventer d'intégration avec Stripe ou un autre prestataire tant qu'elle n'existe pas dans le projet.

### Consultation et visibilité

- Un passager consulte les paiements associés à ses réservations.
- Un conducteur consulte les paiements associés aux trajets qu'il conduit
- Un administrateur peut consulter tous les paiements
- La consultation individuelle est autorisée au passager concerné, au conducteur du trajet ou à un administrateur.

La visibilité de la collection relève de `PaymentVisibilityExtension`.

Ne pas accorder à un utilisateur un accès à un paiement simplement parce qu'il connaît son identifiant.

### Suppression

Il n'existe pas d'opération DELETE pour les paiements.

Les paiements constituent un historique financier et doivent être conservés.

Ne pas proposer de suppression physique ou logique sans nouvelle règle métier explicite.

### Sérialisation

Vérifier les groupes :
- `payment:read`
- `payment:create`
- `payment:update`

Le client peut fournir à la création :
- la réservation
- le mode de paiement

Lors d'un PATCH, seul le statut est modifiable

Les propriétés suivantes sont gérées côté serveur :
- `amount`
- `currency`
- `providerTransactionId`
- `confirmedBy`
- `paidAt`

Le client ne doit pas pouvoir modifier ces propriétés directement

### Intégrité et concurrence

Un seul paiement actif (`PENDING` ou `SUCCEEDED`) est autorisé par réservation

Vérifier que `PaymentProcessor` protège cette règle, y compris lorsque plusieurs demandes de création sont exécutées simultanément.

Ne pas se contenter d'une vérification préalable en PHP si une situation concurrente peut créer deux paiements actifs.

Examiner les transactions, verrous et contraintes disponibles avant de proposer une correction.

## 2. Review

### Rôle métier

Un avis est une évaluation laissée par un passager à propos du conducteur d'une réservation terminée.

Le système d'évaluation est volontairement unidirectionnel :
- Le passager évalue le conducteur.
- Le conducteur n'évalue pas les passagers.
- Seuls les conducteurs disposent d'une note moyenne.

### Création d'un avis

- Seul le passager de la réservation peut déposer un avis
- La réservation doit être au statut `COMPLETED`
- L'auteur est l'utilisateur connecté
- Le conducteur évalué est déduit du trajet associé à la réservation.
- Le client ne choisit ni l'auteur ni le destinataire de l'avis.
- Un seul avis est autorisé par réservation.
- Une tentative de dépôt par le conducteur ou un autre utilisateur doit être refusée.

La création et les contrôles métier relèvent de `ReviewProcessor`.

### Unicité

L'unicité d'un avis par réservation est garantie par :
- Une contrainte d'unicité en base.
- Un contrôle dans `ReviewProcessor`, permettant de retourner une erreur métier explicite.

L'auteur étant toujours le passager de la réservation, il ne doit pas être possible de contourner cette règle en changeant l'auteur.

Ne pas supprimer les protections en base au profit d'une simple vérification applicative.

### Modification d'un avis

- L'auteur peut modifier son avis.
- Un administrateur peut également le modifier.
- Les champs modifiables sont la note et le commentaire.
- L'auteur, le conducteur évalué et la réservation ne doivent pas être librement modifiables.

Vérifier les règles de sécurité de l'opération PATCH et les groupes de sérialisation.

### Validation

- La note doit être comprise entre 1 et 5.
- Le commentaire est facultatif.
- Le commentaire ne doit pas dépasser 1 000 caractères.

Les contraintes Symfony doivent rester cohérentes avec les règles métier.

### Note moyenne du conducteur

La note moyenne du conducteur (`User::$ratingAverage`) est recalculée à chaque création ou modification d'un avis.

Vérifier que :
- Le conducteur évalué est bien celui de la réservation.
- La moyenne prend en compte les avis correspondant à ce conducteur.
- Une modification d'avis entraîne un recalcul.
- Le calcul reste cohérent avec le nombre d'avis.
- Une modification ne provoque pas de double comptabilisation.

Ne pas calculer la moyenne à partir d'une valeur fournie par le client.

Examiner les performances de la requête d'agrégation et l'utilisation de l'index sur `reviewed_user_id`.

### Consultation et visibilité

Les avis sont publics.

Tout utilisateur connecté peut :
- Consulter la collection des avis.
- Consulter un avis individuel.
- Consulter les avis reçus par un conducteur.

La consultation publique des avis ne donne pas accès aux réservations protégées auxquelles ils sont associés.

La réservation est renvoyée sous forme d'IRI ; les informations publiques de l'auteur et du conducteur évalué peuvent être embarquées dans la réponse.

### Suppression

Il n'existe pas d'opération DELETE pour les avis.

Une éventuelle modération administrative pourra être ajoutée ultérieurement.

Ne pas inventer de suppression ou de modération qui ne serait pas implémentée.

### Sérialisation

Vérifier les groupes :
- `review:read`
- `review:create`
- `review:write`

À la création, le client transmet la réservation et les informations autorisées de l'avis.

Les propriétés suivantes sont déterminées côté serveur :
- `author`
- `reviewedUser`

Elles ne doivent pas appartenir aux groupes d'écriture.

La réservation ne doit pas être modifiable après la création de l'avis.

Les champs `rating` et `comment` sont modifiables par l'auteur ou un administrateur selon les autorisations de l'opération.

## 3. Points de vigilance Doctrine

### Payment

Vérifier :
- La cohérence de la relation avec `Booking`.
- La nullabilité de `confirmedBy`.
- L'unicité de `providerTransactionId` lorsqu'il est renseigné.
- La cohérence des montants décimaux et de leur précision.
- La conservation de l'historique des paiements.

### Review

Vérifier :
- La cohérence entre `Review` et `Booking`.
- La cohérence entre `author`, `reviewedUser` et le trajet de la réservation.
- La contrainte d'unicité sur la réservation.
- L'index sur `reviewed_user_id`.
- Les conséquences des options `cascade` sur les suppressions.

Attention à la relation OneToOne entre `Review` et `Booking` : la configuration actuelle comporte `cascade: ['persist', 'remove']` du côté de `Review`. Vérifier soigneusement les conséquences d'une éventuelle suppression d'un avis sur la réservation associée. La suppression d'un avis ne doit pas entraîner accidentellement celle de la réservation.

## 4. Tests attendus

### Payment

- Création par le passager de la réservation.
- Refus de création par un autre utilisateur.
- Montant repris de la réservation.
- Devise fixée à EUR.
- Statut initial `PENDING`.
- Impossibilité de créer deux paiements actifs pour une réservation.
- Protection de cette règle en cas de requêtes concurrentes.
- Respect des transitions de statut.
- Respect des autorisations selon le rôle et le mode de paiement.
- Cohérence de `confirmedBy` et `paidAt`.
- Consultation selon le rôle et la relation avec la réservation.
- Impossibilité de supprimer un paiement via l'API.

### Review

- Création par le passager d'une réservation terminée.
- Refus de création par le conducteur.
- Refus de création par un utilisateur extérieur.
- Refus si la réservation n'est pas `COMPLETED`.
- Auteur déduit de l'utilisateur connecté.
- Conducteur évalué déduit du trajet.
- Unicité d'un avis par réservation.
- Validation de la note.
- Validation de la longueur du commentaire.
- Modification par l'auteur.
- Modification par un administrateur.
- Refus de modification par un autre utilisateur.
- Recalcul de la moyenne après création.
- Recalcul de la moyenne après modification.
- Consultation publique des avis.
- Impossibilité de supprimer un avis via l'API.

## 5. Consignes de revue Copilot

Lorsqu'une anomalie est détectée :
- Identifier la règle métier concernée.
- Décrire le comportement actuel et le comportement attendu.
- Expliquer les conséquences fonctionnelles, financières ou de sécurité.
- Proposer une correction concrète.
- Vérifier les interactions entre entités, Processors, Services, Query Extensions et contrôles d'accès.

Ne pas :
- Permettre au client de choisir le montant ou la devise d'un paiement.
- Autoriser une transition de paiement non prévue.
- Permettre plusieurs paiements actifs pour une même réservation.
- Supprimer l'historique des paiements.
- Permettre au conducteur d'évaluer ses passagers.
- Permettre à un utilisateur d'évaluer un trajet auquel il n'a pas participé comme passager.
- Permettre plusieurs avis pour une réservation.
- Permettre au client de choisir l'auteur ou le conducteur évalué.
- Modifier arbitrairement la note moyenne d'un conducteur.
- Inventer des règles métier absentes du code ou de la documentation.
