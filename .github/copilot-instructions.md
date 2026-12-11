# ShareTrips API — Instructions pour la revue de code Copilot

## 1. Contexte du projet

ShareTrips API est une API REST de covoiturage développée avec PHP, Symfony, API Platform et Doctrine ORM.

L'application gère :
- Les comptes utilisateurs et les véhicules.
- Les trajets de covoiturage et les étapes intermédiaires.
- Les réservations et les paiements.
- Les conversations et les messages.
- Les notifications.
- Les avis.

## 2. Architecture du projet

Le projet suit une architecture orientée API Platform.

### Entity/

Contient les entités Doctrine représentant le modèle métier de l'application.

- Les relations entre les entités doivent rester cohérentes.
- Les invariants métier doivent être préservés.
- Éviter d'introduire une logique inutile dans les entités.
- Utiliser des enums PHP pour les statuts, les types et les méthodes prédéfinis.

### Processor/

Contient les State Processors d'API Platform.

- Gérer les opérations d'écriture et la logique métier associée.
- Conserver des responsabilités bien définies.
- Déléguer les traitements réutilisables ou complexes aux services lorsque cela est pertinent.
- Garantir le respect des autorisations et des règles métier.
- Éviter les duplications inutiles entre les processeurs.

### Query/Extension/

Contient les extensions de requêtes Doctrine d'API Platform.

- Personnaliser la récupération des ressources.
- Appliquer les restrictions d'accès et les filtres contextuels.
- Garantir qu'un utilisateur ne puisse pas récupérer des ressources auxquelles il n'est pas autorisé à accéder.
- Éviter les requêtes inutiles en base de données.

### Service/

Contient les services applicatifs réutilisables.

- Conserver des responsabilités ciblées pour chaque service.
- Éviter les dépendances inutiles.
- Ne pas dupliquer une logique métier déjà implémentée ailleurs.

### DataFixtures/

Contient les fixtures utilisées pour alimenter la base de données.

- Maintenir la cohérence des relations entre les entités.
- Respecter les contraintes de la base de données.
- Garantir des fixtures déterministes dans la mesure du possible.

### ApiResource/ et Controller/

Ces répertoires sont actuellement vides.

Ne pas suggérer automatiquement la création de contrôleurs ou de ressources API personnalisées.

Évaluer d'abord si l'architecture API Platform existante propose déjà une solution adaptée au besoin.

## 3. Qualité générale du code

Appliquer les principes suivants :

- SOLID.
- Clean Code.
- DRY.
- Séparation des responsabilités.
- Lisibilité et maintenabilité.

Éviter les abstractions inutiles et la sur-ingénierie.

Respecter l'architecture existante et les conventions de codage du projet.

Ne pas suggérer une refactorisation uniquement parce qu'une autre implémentation est possible.

## 4. Symfony et Doctrine

Porter une attention particulière aux éléments suivants :

- Injection de dépendances.
- Gestion appropriée des exceptions.
- Relations entre les entités Doctrine.
- Cohérence des données en base.
- Gestion des transactions.
- Performances des requêtes.
- Contraintes de validation.
- Utilisation appropriée des composants Symfony.

Éviter de placer la logique métier dans une couche architecturale inadaptée.

## 5. API Platform

Vérifier les points suivants :

- Utilisation correcte des State Processors.
- Utilisation correcte des Doctrine Query Extensions.
- Gestion de la sécurité au niveau des opérations.
- Validation des données entrantes.
- Groupes de sérialisation.
- Codes de statut HTTP.
- Contrôle d'accès aux ressources.
- Cohérence entre les différentes opérations de l'API.

Ne pas recommander de remplacer les mécanismes existants d'API Platform par des contrôleurs personnalisés sans justification claire.

## 6. Sécurité

Porter une attention particulière aux risques suivants :

- Authentification et autorisation.
- Propriété des ressources.
- Vulnérabilités IDOR (accès direct non autorisé à une ressource).
- Exposition d'informations sensibles.
- Validation des données entrantes.
- Gestion des mots de passe.
- Contournement des contrôles d'accès.
- Vulnérabilités de type Mass Assignment (modification non autorisée de propriétés).

Ne jamais considérer que les restrictions mises en place dans le frontend suffisent à garantir la sécurité.

## 7. Règles métier

ShareTrips est une application de covoiturage.

Porter une attention particulière aux éléments suivants :

- Disponibilité et statut des trajets.
- Disponibilité des places pour les réservations.
- Autorisations des conducteurs et des passagers.
- Cohérence entre les réservations et les paiements.
- Accès des utilisateurs aux conversations et aux messages.
- Propriété des véhicules.
- Autorisations liées aux avis.
- Visibilité des notifications.

Toujours vérifier les règles métier à partir de l'implémentation existante et des exigences du projet.

Ne pas inventer de contraintes métier.

## 8. Tests

Vérifier que les modifications sont couvertes par des tests appropriés.

Le projet utilise PHPUnit et Behat.

Porter une attention particulière aux éléments suivants :

- Règles métier.
- Cas limites.
- Autorisations.
- Données invalides.
- Cohérence des données en base.
- Risques de régression.

Ne pas considérer que la réussite des tests garantit l'absence de bugs.

## 9. Critères de revue de code

Signaler uniquement les problèmes qui nécessitent une action.

Pour chaque problème identifié :

- Expliquer le problème.
- Identifier le code concerné.
- Expliquer les conséquences potentielles.
- Proposer une correction concrète.

Classer les problèmes par niveau de priorité :

- **Critique** : problèmes graves de sécurité ou d'intégrité des données.
- **Élevée** : défauts fonctionnels ou de sécurité importants.
- **Moyenne** : bugs affectant des scénarios spécifiques.
- **Faible** : problèmes mineurs de maintenabilité.

Ne pas présenter des problèmes hypothétiques comme des vulnérabilités avérées.

Ne pas générer de commentaires portant uniquement sur des préférences stylistiques.

## Langue et conventions rédactionnelles

- Rédiger les commentaires PHP, les PHPDoc et les explications métier en français.
- Rédiger les instructions de revue de code en français.
- Conserver les noms techniques anglais lorsqu'ils correspondent aux conventions du framework ou du langage (State Processor, Query Extension, Entity, Repository, etc.).
- Ne pas traduire les noms de classes, méthodes, propriétés, variables, annotations ou concepts techniques.
- Lorsqu'un commentaire existant est modifié, conserver le français et respecter le style rédactionnel déjà utilisé dans le projet.
- Ne pas ajouter de commentaires qui répètent simplement ce que le code exprime déjà.
