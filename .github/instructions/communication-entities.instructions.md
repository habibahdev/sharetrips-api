---
applyTo: "src/Entity/{Conversation,Message,Notification}.php"
---

# Instructions de revue de code — Communication et notifications

## 1. Conversation

### Rôle métier

Une conversation est un fil de discussion associé à un trajet. Elle relie exactement deux participants :
- Le conducteur du trajet.
- Un passager intéressé par ce trajet.

Le passager n'a pas besoin d'avoir réservé pour ouvrir une conversation.

### Règles métier

- Une conversation concerne obligatoirement un trajet.
- Une conversation possède un conducteur et un passager.
- Le conducteur doit être celui du trajet associé.
- Le passager ne peut pas être le conducteur du trajet.
- Une seule conversation est autorisée par couple `(trip, passenger)`.
- Cette unicité est garantie par une contrainte en base et un contrôle dans `ConversationProcessor`.
- Le client transmet uniquement le trajet lors de la création.
- Le passager est déduit de l'utilisateur connecté.
- Le conducteur est déduit du conducteur du trajet.
- Une conversation ne peut pas être créée pour un trajet annulé.
- Il n'existe pas d'opération de modification ou de suppression d'une conversation.

Ne pas permettre au client de choisir librement le conducteur ou le passager.

### Autorisations et visibilité

- La collection `/api/conversations` ne retourne que les conversations auxquelles l'utilisateur connecté participe.
- Cette restriction s'applique également aux administrateurs.
- La consultation d'une conversation individuelle est réservée à ses deux participants.
- Un administrateur ne bénéficie pas d'un accès global aux conversations.

La restriction de la collection relève de `ConversationVisibilityExtension`. Les contrôles de création relèvent de `ConversationProcessor`.

### Date de dernière activité

`lastMessageAt` représente la date du dernier message de la conversation.

- Elle est initialisée à la création de la conversation.
- Elle est actualisée lorsqu'un message est envoyé.
- La liste des conversations est triée par `lastMessageAt` décroissant.

Ne pas modifier cette date lors d'une opération qui ne correspond pas à l'envoi d'un message, sauf si une règle métier explicite le prévoit.

### Méthode `hasParticipant()`

Cette méthode permet de vérifier si un utilisateur est le conducteur ou le passager.

Vérifier notamment :
- Qu'un utilisateur sans identifiant n'est jamais considéré comme participant.
- Que la comparaison des identifiants est stricte.
- Que cette méthode reste cohérente avec les règles de sécurité des opérations et les contrôles du `MessageProcessor`.

## 2. Message

### Rôle métier

Un message est un contenu échangé entre les deux participants d'une conversation.

### Création

- Seul un participant de la conversation peut envoyer un message.
- L'expéditeur est toujours déduit de l'utilisateur connecté.
- Le client ne doit jamais pouvoir choisir librement l'expéditeur.
- Le contenu ne doit pas être vide.
- Le contenu est limité à 2 000 caractères.
- La conversation doit être définie.
- Le message ne peut pas être modifié après son envoi.

La création et les contrôles métier relèvent de `MessageProcessor`.

### Lecture d'un message

- Seuls les participants de la conversation peuvent consulter ses messages.
- Un administrateur ne bénéficie pas d'un accès global aux messages.
- Les messages supprimés logiquement sont masqués des collections.
- Un message supprimé logiquement doit renvoyer une réponse 404 lorsqu'il est consulté individuellement.

La visibilité relève de `MessageVisibilityExtension` et des contrôles de sécurité des opérations.

### Marquage comme lu

Seul le destinataire du message peut le marquer comme lu.

Le destinataire est l'autre participant de la conversation, et non l'expéditeur.

Règles :
- Un message non lu peut être marqué comme lu.
- Le passage à l'état lu renseigne `readAt`.
- Un message déjà lu ne doit pas être marqué à nouveau avec une nouvelle date de lecture.
- Un message lu ne peut pas redevenir non lu.
- Une tentative de passage à `false` ne doit pas réinitialiser son état.

La méthode `isRecipient()` doit continuer à vérifier que l'utilisateur est participant de la conversation et qu'il n'est pas l'expéditeur.

La cohérence entre `isRead` et `readAt` doit être préservée.

### Suppression logique

La suppression d'un message est une suppression logique.

- Seul l'expéditeur peut supprimer son message.
- La suppression renseigne `deletedAt`.
- La ligne reste présente en base.
- Le message disparaît des listes accessibles par l'API.
- Sa consultation individuelle renvoie 404.
- La conservation en base permet notamment de préserver les éléments nécessaires à la modération ou au traitement de litiges.

La suppression relève de `MessageSoftDeleteProcessor`.

Ne pas remplacer cette suppression logique par une suppression physique ou une suppression en cascade.

### Tri et performances

- Les messages d'une conversation sont ordonnés par date de création croissante dans la relation Doctrine.
- La liste générale des messages est triée du plus récent au plus ancien.
- L'index `(conversation_id, created_at)` doit être préservé lorsqu'il est pertinent pour les requêtes.
- Vérifier les risques de chargements inutiles des conversations et des participants.

## 3. Notification

### Rôle métier

Une notification informe un utilisateur d'un événement métier survenu dans ShareTrips.

Les notifications sont générées par le système, jamais directement par le client.

### Création

- Il n'existe pas d'opération POST publique pour créer une notification.
- Une tentative de création via l'API doit être refusée.
- Les notifications sont créées par `NotificationService`.
- Les événements déclencheurs sont notamment liés aux réservations, annulations, modifications de trajets, paiements, messages et avis.
- Les processors appellent le service lorsqu'un événement métier doit produire une notification.

Ne pas déplacer arbitrairement la génération des notifications dans les entités.

Ne pas permettre au client de choisir le destinataire, le type ou le contenu d'une notification.

### Destinataire et visibilité

- Chaque notification appartient à un destinataire.
- Le destinataire est déterminé côté serveur.
- Un utilisateur ne peut consulter que ses propres notifications.
- Cette restriction s'applique également aux administrateurs.
- Un utilisateur ne peut consulter, modifier ou supprimer que ses propres notifications.
- Le destinataire n'est pas exposé dans les groupes de sérialisation.

Vérifier que les contrôles d'accès et les éventuelles Query Extensions respectent ces règles.

### Lecture

Le destinataire peut marquer une notification comme lue.

Règles :
- Une notification non lue peut être marquée comme lue.
- Le passage à l'état lu renseigne `readAt`.
- Une notification déjà lue conserve sa première date de lecture.
- Une notification lue ne peut pas redevenir non lue.
- Une tentative de passage à `false` ne doit pas réinitialiser son état.

La cohérence entre `isRead` et `readAt` doit être préservée.

### Suppression

Le destinataire peut supprimer ses propres notifications.

Contrairement aux messages, les notifications ne suivent pas la règle de suppression logique décrite dans `Message`.

Ne pas appliquer automatiquement à `Notification` le comportement de `MessageSoftDeleteProcessor`.

### Filtres et tri

Les notifications peuvent être filtrées par :
- `isRead`.
- `type`.

La valeur `isRead=false` permet notamment de récupérer les notifications non lues.

La pagination permet d'utiliser `totalItems` comme compteur de notifications correspondant à la requête.

Les notifications sont triées de la plus récente à la plus ancienne.

Préserver la pertinence de l'index `(recipient_id, is_read)` pour les requêtes de notifications non lues.

### Objet métier associé

`relatedEntityType` et `relatedEntityId` désignent l'objet concerné par la notification.

Cette association est volontairement polymorphe et ne repose pas sur une clé étrangère Doctrine.

Ne pas ajouter automatiquement une relation Doctrine vers une entité métier particulière.

Vérifier que les valeurs enregistrées permettent à l'application de retrouver le bon objet sans introduire de dépendance inutile entre les notifications et toutes les entités métier.

## 4. Sérialisation et sécurité

Vérifier particulièrement les groupes de sérialisation.

### Conversation
- `conversation:read` : informations consultables par les participants.
- `conversation:create` : permet de transmettre le trajet lors de la création.

Le conducteur, le passager, les dates et les messages ne doivent pas être librement modifiables par le client.

### Message
- `message:read` : informations consultables sur un message.
- `message:create` : contenu et conversation nécessaires à la création.
- `message:update` : uniquement les données modifiables lors de la mise à jour, notamment `isRead`.

L'expéditeur, les dates de création, de lecture et de suppression sont gérés côté serveur.

Le contenu ne doit pas être modifiable après l'envoi.

### Notification
- `notification:read` : informations consultables par le destinataire.
- `notification:update` : permet de modifier l'état de lecture.

Le destinataire, le contenu, le type, les dates et l'objet associé sont gérés côté serveur.

Les groupes de sérialisation ne remplacent pas les contrôles d'autorisation.

## 5. Tests attendus

### Conversation
- Création par un utilisateur connecté.
- Déduction correcte du passager et du conducteur.
- Impossibilité de créer une conversation avec son propre trajet.
- Impossibilité de créer une conversation pour un trajet annulé.
- Unicité d'une conversation par couple trajet/passager.
- Accès réservé aux participants.
- Visibilité limitée aux conversations de l'utilisateur, y compris pour un administrateur.
- Actualisation de `lastMessageAt` lors de l'envoi d'un message.
- Tri des conversations par dernière activité.

### Message
- Création par un participant.
- Refus de création par un utilisateur extérieur à la conversation.
- Déduction de l'expéditeur côté serveur.
- Validation du contenu et de sa longueur.
- Impossibilité de modifier le contenu après l'envoi.
- Lecture réservée aux participants.
- Marquage comme lu réservé au destinataire.
- Conservation de la première date de lecture.
- Impossibilité de repasser un message lu à non lu.
- Suppression réservée à l'expéditeur.
- Conservation en base après suppression logique.
- Masquage des messages supprimés dans les collections.
- Réponse 404 pour un message supprimé consulté individuellement.

### Notification
- Création par `NotificationService`.
- Impossibilité de créer une notification via POST.
- Visibilité limitée au destinataire, y compris pour un administrateur.
- Modification de l'état de lecture réservée au destinataire.
- Conservation de la première date de lecture.
- Impossibilité de repasser une notification lue à non lue.
- Suppression réservée au destinataire.
- Fonctionnement des filtres `isRead` et `type`.
- Tri chronologique décroissant.

## 6. Consignes de revue

Lorsqu'une anomalie est détectée :
- Identifier précisément la règle métier concernée.
- Expliquer le comportement actuel et le comportement attendu.
- Indiquer les conséquences fonctionnelles ou de sécurité.
- Proposer une correction concrète.
- Vérifier les interactions entre entités, Processors, Services, Query Extensions et règles de sécurité.

Ne pas :
- Donner un accès global aux administrateurs aux conversations, messages ou notifications.
- Permettre au client de choisir un expéditeur ou un destinataire.
- Permettre de modifier le contenu d'un message après son envoi.
- Réinitialiser un état de lecture.
- Remplacer la suppression logique des messages par une suppression physique.
- Appliquer automatiquement la suppression logique des messages aux notifications.
- Créer des notifications directement depuis les opérations API.
- Inventer des règles métier absentes du code ou de la documentation.
