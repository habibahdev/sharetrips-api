# language: fr
    Fonctionnalité: Messagerie entre passager et conducteur
        Pour s'organiser
        En tant qu'utilisateur
        Je veux échanger avec l'autre personne d'un trajet, sans que d'autres lisent nos messages

    Scénario: Un passager écrit au conducteur sans l'inonder de notifications
        Quand "emma@apiplatform.test" envoie une requête GET sur "/api/trips?departure=Caen"
        Et je mémorise comme "caen" l'élément de la liste qui correspond à :
            | departure | Caen |
        Et "emma@apiplatform.test" envoie une requête POST sur "/api/conversations" avec le corps :
        """
        {"trip": "{caen}"}
        """
        Alors le code de réponse est 201
        Et je mémorise la valeur de "@id" comme "conversation"
        Quand "emma@apiplatform.test" envoie une requête POST sur "/api/messages" avec le corps :
        """
        {"conversation": "{conversation}", "content": "Bonjour, il reste de la place ?"}
        """
        Alors le code de réponse est 201
        Et le champ "sender.firstName" vaut "Emma"
        Et le champ "isRead" vaut false
        Et "bob@apiplatform.test" a 2 notifications de type "new_message"

    Scénario: Seul le destinataire marque un message comme lu
        Quand "alice@apiplatform.test" envoie une requête GET sur "/api/messages?isRead=false"
        Et je mémorise comme "message" le premier élément de la liste
        Et "claire@apiplatform.test" envoie une requête PATCH sur "{message}" avec le corps :
        """
          {"isRead": true}
          """
        Alors le code de réponse est 403
        Quand "alice@apiplatform.test" envoie une requête PATCH sur "{message}" avec le corps :
        """
          {"isRead": true}
          """
        Alors le code de réponse est 200
        Et le champ "isRead" vaut true

    Scénario: Seul l'expéditeur supprime son message, qui disparaît ensuite
        Quand "claire@apiplatform.test" envoie une requête GET sur "/api/messages"
        Et je mémorise comme "message" l'élément de la liste qui correspond à :
            | content | Parfait, merci ! À dans 5 jours. |
        Et "alice@apiplatform.test" envoie une requête DELETE sur "{message}"
        Alors le code de réponse est 403
        Quand "claire@apiplatform.test" envoie une requête DELETE sur "{message}"
        Alors le code de réponse est 204
        Quand "claire@apiplatform.test" envoie une requête GET sur "{message}"
        Alors le code de réponse est 404

    Scénario: Une personne étrangère à la conversation n'y a pas accès
        Quand "claire@apiplatform.test" envoie une requête GET sur "/api/conversations"
        Et je mémorise comme "conversation" le premier élément de la liste
        Et "emma@apiplatform.test" envoie une requête GET sur "{conversation}"
        Alors le code de réponse est 403

