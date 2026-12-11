---
applyTo: "src/Query/Extension/**/*.php"
---

# Instructions de revue - Doctrine Query Extensions

## Architecture

- Respecter le mécanisme `QueryCollectionExtensionInterface` ou `QueryItemExtensionInterface` d'API Platform selon le besoin.
- Utiliser les extensions pour personnaliser les requêtes Doctrine et contrôler les données retournées.
- Ne pas déplacer systématiquement cette logique dans des contrôleurs ou des providers personnalisés.
- Respecter les alias générés par Doctrine et éviter les hypothèses sur leur nom.

## Sécurité et visibilité des données

- Vérifier que les collections ne retournent que les ressources accessibles à l'utilisateur courant.
- Prendre en compte les rôles et les permissions.
- Vérifier explicitement le cas d'un utilisateur non authentifié ou dont le type ne correspond pas à l'entité attendue.
- Éviter les fuites de données entre utilisateurs.
- Ne pas confondre filtrage de collections et contrôle d'accès aux ressources individuelles : les deux doivent être vérifiés séparément.

## Règles métier des trajets

Pour `TripExtension`, respecter les règles suivantes :

- Un administrateur peut consulter tous les trajets.
- Un utilisateur non administrateur voit les trajets `published` et `full`.
- Un conducteur voit également ses propres trajets, quel que soit leur statut.
- Un utilisateur qui ne correspond pas à une entité `User` ne doit pas obtenir de résultats.
- Le filtrage concerne les collections et ne doit pas être retenu automatiquement aux opérations de consultation individuelle.

## Qualité des requêtes

- Utiliser des paramètres Doctrine plutôt que de concaténer des valeurs dans le DQL.
- Utiliser les valeurs des enums (`->value`) lorsque les colonnes sont stockées sous forme de chaînes.
- Éviter les conditions SQL/DQL inutiles.
- Préserver les filtres et tris déjà appliqués par API Platform.
- Vérifier les interactions avec les autres extensions et filtres.

## Tests attendus

Vérifier notamment :

- Collection consultée par un administrateur.
- Collection consultée par un utilisateur connecté.
- Collection consultée sans utilisateur authentifié.
- Visibilité des trajets selon leur statut.
- Visibilité des propres trajets du conducteur.
- Absence de visibilité des trajets terminés ou annulés des autres utilisateurs.
- Différence entre les opérations de collection et de consultation individuelle.

Ne pas inventer de règles de visibilité supplémentaires.
