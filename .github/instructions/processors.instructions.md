---
applyTo: "src/Processor/**/*.php"
---

# Instructions de revue - State Processors

## Architecture

- Respecter le fonctionnement des State Processors d'API Platform.
- Les processeurs sont responsables de l'application des règles métier lors des opérations d'écriture.
- Déléguer la persistance au processeur Doctrine injecté lorsqu'il est utilisé.
- Éviter de déplacer systématiquement la logique métier dans des contrôleurs.
- Utiliser les services existants pour les traitements transversaux et réutilisables.

## Règles métier

- Vérifier que les règles métier sont appliquées côté serveur, indépendamment des données envoyées par le client.
- Vérifier les droits de l'utilisateur connecté avant toute modification
- Vérifier les transitions de statut autorisées et refuser les transitions invalides.
- Ne pas supposer qu'une propriété est immuable uniquement parce que l'interface ne permet pas de la modifier.
- Vérifier que les données sensibles ou calculées côté serveur ne peuvent pas être imposées par le client.

## Réservations

Respecter les règles métier suivantes :

- Le passager est toujours l'utilisateur authentifié.
- Le prix par place est copié depuis le trajet au moment de la réservation.
- Un conducteur ne peut pas réserver son propre trajet.
- Un trajet complet, annulé, en cours, terminé ou déjà parti ne peut pas être réservé.
- Un passager ne peut avoir qu'une réservation confirmée par trajet.
- Le nombre de places réservées ne peut pas dépasser les places disponibles.
- Un trajet passe à `full` lorsque toutes ses places sont réservées.
- L'annulation libère les places et peut faire repasser un trajet de `full` à `published`.
- Une réservation clôturée ne peut plus changer de statut.

Transitions autorisées :

- `confirmed → cancelled` : passager ou administrateur.
- `confirmed → completed` : conducteur ou administrateur.
- `confirmed → no_show` : conducteur ou administrateur.

## Transactions et concurrence

- Vérifier que les opérations sensibles à la concurrence sont protégées par une transaction.
- Pour les réservations, respecter le verrouillage pessimiste du trajet.
- Vérifier que les contrôles de disponibilité sont effectués après acquisition du verrou.
- Éviter les risques de surbooking.
- Vérifier que les notifications et autres effets secondaires restent cohérents avec la transaction.

## Notifications

- Vérifier que chaque notification correspond réellement à l'événement métier qui vient de se produire.
- Ne pas déclencher une notification d'annulation pour une réservation terminée ou simplement inchangée.
- Éviter les notifications en double.
- Tenir compte de la disponibilité de l'identifiant de l'entité lors de la création des notifications.

## Qualité de code

- Respecter SOLID, Clean Code et DRY sans introduire de complexité inutile.
- Éviter les variables inutilisées et les branches redondantes.
- Préférer des méthodes privées explicites pour isoler les contrôles métier.
- Utiliser des exceptions HTTP adaptées au contexte.
- Conserver un typage strict et des annotations PHPDoc cohérentes.

## Tests attendus

Vérifier la couverture des cas suivants :

- Utilisateur non authentifié.
- Utilisateur sans les droits nécessaires.
- Transitions de statuts autorisées ou interdites.
- Données client modifiées de manière non autorisée.
- Limites de disponibilités et réservations simultanées.
- Mise à jour sans changement de statut.
- Notifications déclenchées uniquement pour les événements appropriés.
- Échec de persistance et rollback de transaction.

Ne pas proposer de tests qui ne correspondent pas aux règles métier existantes.
Ne pas inventer de nouvelles règles métier.
