---
applyTo: "src/Entity/**/*.php"
---

# Instructions de revue - Entités Doctrine

## 1. Rôle des entités

Les entités représentent le modèle métier de ShareTrips et assurent la cohérence de leurs données.

- Respecter les responsabilités des entités Doctrine.
- Privilégier des propriétés privées et des accesseurs explicites.
- Éviter d'y placer des traitements qui relèvent des State Processors ou des services.
- Préserver les invariants métier.
- Éviter les abstractions et les méthodes inutiles.
- Respecter les conventions de nommage et de typage existantes.

## 2. Relations Doctrine

Vérifier systématiquement :

- La cohérence des relations entre les entités.
- La distinction entre le côté propriétaires (`owning side`) et le côté inverse (`inverse side`).
- La bonne synchronisation des deux côtés d'une relation lorsque cela est nécessaire.
- La pertinence des options `cascade` et `orphanRemoval`.
- La cohérence des contraintes `nullable`.
- La pertinence des index en fonction des requêtes réellement effectuées.

Pour les relations bidirectionnelles, vérifier que les méthodes `add`, `remove` et `set` maintiennent correctement les relations.

Ne pas ajouter automatiquement des cascades ou des suppressions en cascade sans justification métier.

## 3. Validation et sérialisation

- Vérifier que les contraintes Symfony Validator correspondent aux règles métier.
- Vérifier la cohérence des groupes de sérialisation.
- Distinguer les propriétés accessibles en lecture de celles modifiables en écriture.
- Vérifier que les propriétés sensibles ou calculées ne sont pas exposées inutilement.
- Ne pas considérer les groupes de sérialisation comme un mécanisme suffisant de contrôle d'accès.
- Vérifier que les contraintes de validation sont appliquées avec les bons groupes.

Les propriétés calculées et les données déterminées par le serveur ne doivent pas devenir modifiables par le client sans justification.

## 4. Enums et statuts

- Utiliser les enums PHP extensions pour les statuts, types et méthodes prédéfinis.
- Éviter les chaînes de caractères codées en dur lorsqu'un enum existe.
- Préserver la cohérence entre les valeurs des enums et leur représentation en base de données.
- Ne pas permettre à une entité de contourner les transitions de statut contrôlées par les State Processors.

Les règles de transition métier doivent rester centralisées dans les processeurs concernés.

## 5. Règles métier propres aux entités

### Booking

- Une réservation appartient à un passager et à un trajet.
- Le passager et le trajet sont obligatoires en base de données.
- Le nombre de places réservées doit être strictement positif.
- Le prix par place est conservé au moment de la réservation.
- Le prix total correspond au prix par place multiplié par le nombre de places.
- Le total doit être recalculé lorsque le nombre de places ou le prix par place change.
- Utiliser une arithmétique décimale précise, sans calcul en nombres flottants.
- Le statut initial est `confirmed`.
- Le statut est modifiable uniquement dans le cadre des opérations autorisées par le processeur.
- Les paiements et l'avis associé doivent conserver des relations cohérentes avec la réservation.

Attention :

- `pricePerSeat` et `totalPrice` sont des propriétés en lecture seule pour le client.
- `passenger` est déterminé par l'utilisateur authentifié lors de la création.
- `totalPrice` est une valeur calculée : éviter qu'une modification indépendante puisse rendre le montant incohérent.
- Ne pas déplacer les règles de réservation ou les transitions de statut dans l'entité.

### Trip

- Un trajet appartient à un conducteur et à un véhicule.
- Le conducteur est déterminé côté serveur lors de la création.
- Le véhicule et les arrêts sont modifiables uniquement à la création selon les groupes de sérialisation actuels.
- Le statut initial est `published`.
- Les transitions de statut sont contrôlées par `TripProcessor`.
- Les étapes intermédiaires sont ordonnées par leur position.
- Les relations avec les réservations et les étapes doivent rester cohérentes.

Attention :
- Le nombre de places proposées doit être strictement positif.
- Le prix par place doit être positif ou nul.
- La date de départ doit être future lors de la création.
- La date d'arrivée estimée, lorsqu'elle est renseignée, doit être postérieure à la date de départ.
- Le nombre de places disponibles est une donnée calculée et exposée uniquement en lecture.
- Le calcul des places prises tient en compte des réservations `confirmed` et `completed`.
- Les réservations annulées et les absences (`no_show`) ne doivent pas être comptabilisées comme des places prises.

### User

Un compte représente un utilisateur unique de ShareTrips. Un même utilisateur peut être conducteur et passager.

#### Règles à respecter

- L'adresse e-mail doit être unique et valide.
- L'adresse e-mail ne peut être modifiée ni par l'utilisateur ni par l'administrateur via l'API.
- Le mot de passe stocké doit être haché.
- Le client transmet `plainPassword`, jamais le hash du mot de passe.
- `UserPasswordHasher` transforme le mot de passe avant l'enregistrement.
- Chaque utilisateur possède au minimum `ROLE_USER`.
- Les rôles ne sont jamais modifiables directement par le client.
- Le statut du compte est contrôlé par `UserChecker` lors de l'authentification.
- Le statut du compte peut être modifié uniquement par un administrateur.
- Le téléphone est facultatif.
- Les informations de vérification d'identité ne sont pas modifiables librement par le client.
- Les notes et leur nombre ne sont pas des valeurs librement fournies par le client.

#### Groupes de sérialisation

Vérifier les groupes suivants :

- `user:read` : informations accessibles au titulaire du compte et aux administrateurs.
- `user:public` : identifiant, prénom, nom et note moyenne, pour l'affichage dans les autres ressources.
- `user:write` : uniquement les propriétés modifiables par le titulaire du compte, notamment prénom, nom, téléphone et mot de passe.
- Groupe d'administration dédié : permet de modifier le statut du compte uniquement dans une opération réservée aux administrateurs.

L'adresse e-mail ne doit appartenir à `user:write`. Son groupe d'écriture doit être réservé aux opérations administratives et accompagné d'un contrôle d'accès approprié.

Les propriétés `roles`, `password`, `isVerified` et les notes ne doivent pas être modifiables directement par le client.

Ne pas considérer les groupes de sérialisation comme un mécanisme d'autorisation suffisant : vérifier également les règles `security` des opérations API Platform.


#### Suppression du compte

La suppression physique d'un utilisateur ne doit pas compromettre les relations métier existantes.

La suppression peut échouer lorsque l'utilisateur possède des véhicules, des trajets ou des réservations.

La désactivation ou l'anonymisation du compte doit être privilégiée lorsque les données métier doivent être conservées.

Ne pas inventer de procédure de suppression ou d'anonymisation sans vérifier les mécanismes existants.

## 6. Calculs et cohérence des données

- Éviter les calculs financiers avec des nombres flottants.
- Vérifier la précision des colonnes `DECIMAL`.
- Vérifier que les propriétés calculées restent cohérentes après modification de leurs dépendances.
- Éviter les setters publics permettant de modifier indépendamment des valeurs qui devraient être calculées.
- Vérifier les valeurs nulles et les états intermédiaires possibles lors de la construction d'une entité.

## 7. Performances Doctrine

- Identifier les risques de chargement excessif des relations.
- Être attentif aux requêtes N+1.
- Éviter de parcourir des collections potentiellement volumineuses sans justification.
- Vérifier le coût des méthodes calculées appelées lors de la sérialisation.
- Ne pas proposer systématiquement de charger toutes les relations en mémoire.
- Tenir compte des Query Extensions et des requêtes spécifiques déjà présentes dans le projet.

## 8. Qualité et commentaires

- Respecter SOLID, Clean Code et DRY sans sur-ingénierie.
- Rédiger les commentaires, PHPDoc et explications métier en français.
- Conserver les termes techniques anglais lorsqu'ils correspondent aux conventions du framework.
- Éviter les commentaires qui répètent simplement le fonctionnement du code.
- Documenter les choix métier et les comportements qui ne sont pas évidents.

## 9. Tests attendus

Vérifier notamment :

- Les valeurs initiales des entités.
- Les contraintes de validation.
- La cohérence des relations bidirectionnelles.
- Les calculs de montants.
- Les changements des propriétés dont dépend un calcul.
- Les valeurs nulles et les cas limites.
- Les comportements des propriétés calculées.
- La cohérence des statuts et des enums.

Ne pas imposer des tests unitaires pour chaque getter ou setter sans logique particulière.

Ne pas inventer de nouvelles règles métier.
