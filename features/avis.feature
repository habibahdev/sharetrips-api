# language: fr
Fonctionnalité: Avis sur un conducteur
    Pour informer les futurs passagers
    En tant que passager
    Je veux noter le conducteur d'un trajet terminé, sans que le conducteur puisse noter ses passagers

    Contexte:
        Quand "emma@apiplatform.test" envoie une requête GET sur "/api/bookings"
        Et je mémorise comme "reservation" l'élément de la liste qui correspond à :
            | status | confirmed |

    @lecture
    Scénario: Les avis sont publics
        Quand "emma@apiplatform.test" envoie une requête GET sur "/api/reviews"
        Alors la liste contient 1 élément
        Et le champ "member.0.rating" vaut 5

    Scénario: Une réservation non terminée ne peut pas être évaluée
        Quand "emma@apiplatform.test" envoie une requête POST sur "/api/reviews" avec le corps :
      """
      {"booking": "{reservation}", "rating": 4}
      """
        Alors le code de réponse est 422

    Scénario: Le passager note le conducteur d'une réservation terminée
        Quand "bob@apiplatform.test" envoie une requête PATCH sur "{reservation}" avec le corps :
      """
      {"status": "completed"}
      """
        Alors le code de réponse est 200
        Quand "emma@apiplatform.test" envoie une requête POST sur "/api/reviews" avec le corps :
      """
      {"booking": "{reservation}", "rating": 4, "comment": "Bon trajet."}
      """
        Alors le code de réponse est 201
        Et le champ "author.firstName" vaut "Emma"
        Et le champ "reviewedUser.firstName" vaut "Bob"
        Et le champ "rating" vaut 4
        Et "bob@apiplatform.test" a 1 notification de type "new_review"
        Quand "emma@apiplatform.test" envoie une requête POST sur "/api/reviews" avec le corps :
      """
      {"booking": "{reservation}", "rating": 5}
      """
        Alors le code de réponse est 422
        Quand "emma@apiplatform.test" envoie une requête GET sur "/api/trips?departure=Caen"
        Alors le champ "member.0.driver.ratingAverage" vaut "4.00"
        Et le champ "member.0.driver.ratingCount" vaut 1

    Scénario: Le conducteur ne peut pas noter son passager
        Quand "bob@apiplatform.test" envoie une requête PATCH sur "{reservation}" avec le corps :
      """
      {"status": "completed"}
      """
        Alors le code de réponse est 200
        Quand "bob@apiplatform.test" envoie une requête POST sur "/api/reviews" avec le corps :
      """
      {"booking": "{reservation}", "rating": 5}
      """
        Alors le code de réponse est 403
        Quand "emma@apiplatform.test" envoie une requête GET sur "{reservation}"
        Et je mémorise la valeur de "passenger.@id" comme "emma"
        Et "emma@apiplatform.test" envoie une requête GET sur "{emma}"
        Alors le champ "ratingCount" vaut 0
        Et le champ "ratingAverage" vaut null

    Scénario: Une personne étrangère à la réservation ne peut pas l'évaluer
        Quand "claire@apiplatform.test" envoie une requête GET sur "/api/bookings"
        Et je mémorise comme "terminee" l'élément de la liste qui correspond à :
            | status | completed |
        Et "emma@apiplatform.test" envoie une requête POST sur "/api/reviews" avec le corps :
      """
      {"booking": "{terminee}", "rating": 1}
      """
        Alors le code de réponse est 403
