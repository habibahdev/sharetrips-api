---
applyTo: "src/Service/**/*.php"
---

# Instructions - Services métier

## Contexte

Le projet ShareTrips utilise Symfony, API Platform et Doctrine ORM.

Les classes du répertoire `src/Service/` regroupent les traitements métier réutilisables qui ne relèvent pas directement d'une Entity ou d'un State Processor.

Les services doivent rester cohérents avec les règles métier définies dans les Entities et les Processors.

## Règles générales

- Écrire les commentaires et PHPDoc en français.
- Conserver les termes techniques usuels en anglais lorsqu'ils sont plus précis : Entity, State Processor, Query, etc.
- Respecter les principes SOLID, DRY et Clean Code.
- Éviter de dupliquer les règles métier déjà présentes dans les Processors.
- Ne pas introduire de logique métier dans un service qui relève clairement d'un State Processor.
- Privilégier des méthodes explicites, avec une responsabilité clairement définie.
- Injecter les dépendances par le constructeur.
- Utiliser les types PHP et les types de retour appropriés.
- Ne pas ajouter de dépendances ou de couches d'abstraction sans nécessité démontrée.

## NotificationService

`NotificationService` centralise la création des notifications déclenchées par les événements métier.

### Responsabilités

- Construire et persister les notifications
- Déterminer les destinataires à partir des informations métier nécessaires.
- Produire des titres et messages compréhensibles par les utilisateurs.
- Associer, lorsque cela est pertinent, une notification à une Entity via `relatedEntityType` et `relatedEntityId`.
- Éviter les notifications en double lorsque les règles métier le prévoient.

### Règles à respecter

- Les notifications sont créées par les services métier, et non directement par les clients API.
- Ne pas créer de notification depuis une Entity
- Ne pas exposer de méthode permettant au client de choisir librement le destinataire
- Vérifier les conditions de notification avant de persister une nouvelle notification
- Respecter les règles de déduplication existantes :
  - les notifications de modification de trajet non lues sont regroupées par destinataire et trajet
  - les notifications de nouveau message non lues sont regroupées par destinataires et conversation
- Ne pas généraliser cette déduplication à d'autres types de notifications sans décision métier explicite

### Notifications actuellement prises en charge

- Création d'une réservation : confirmation au passager et information au conducteur
- Annulation d'une réservation : information au conducteur
- Annulation d'un trajet : information aux passagers concernés
- Modification d'un trajet : information aux passagers ayant une réservation confirmée
- Confirmation d'un paiement : information aux parties concernées, en excluant la personne qui a confirmé le paiement
- Nouveau message : information à l'autre participant de la conversation
- Nouvel avis : information au conducteur évalué

### Cohérence transactionnelle

- Lorsqu'une notification accompagne une opération métier, sa persistance doit rester cohérente avec cette opération.
- Ne pas introduire de transaction indépendante dans `NotificationService` sans justification
- Les Processors restent responsables de la transaction qui englobe l'opération métier et ses notifications
- Ne pas effectuer de `flush()` systématiquement dans chaque méthode de notification : laisser le composant appelant maîtriser le moment du `flush()`

### Requêtes Doctrine

- Utiliser des paramètres liés dans les requêtes DQL
- Ne pas concaténer directement des valeurs utilisateur dans une requête
- Limiter les requêtes aux données nécessaires
- Être attentif aux requêtes répétées dans les boucles et aux problèmes de performance

## Évolutions et modifications

Avant de modifier un service :

1. Identifier les Processors et les autres services qui l'appellent
2. Vérifier les règles métier concernées
3. Vérifier les effects de bord sur les notifications existantes
4. Préserver la cohérence transactionnelle
5. Adapter les tests PHPUnit et Behat concernés

Ne pas modifier une règle métier simplement pour simplifier le code

Ne pas inventer de nouveaux types de notifications, destinataires ou comportements de déduplication
