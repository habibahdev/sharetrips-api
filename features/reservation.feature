# language: fr
    Fonctionnalité: Réservation d'un trajet
        Pour voyager
        En tant que passager
        je veux réserver des places sans dépasser la capacité du véhicule

    Contexte:
        Quand "emma@apiplatform.test" envoie une requête GET sur "/api/trips?departure=Rouen&destination=Paris"
        Et je mémorise comme "paris" l'élément de la liste qui correspond à :
        | departure | Rouen |
        | destination | Paris |

    Scénario: Réserver les dernières places rend le trajet complet
        Quand "emma@apiplatform.test" envoie une requête POST sur "/api/bookings" avec le corps :
        """
        {"trip": "{paris}", "seatsBooked": 2}
        """
        Alors le code de réponse est 201
        Et le champ "status" vaut "confirmed"
        Et le champ "pricePerSeat" vaut "12.50"
        Et le champ "totalPrice" vaut "25.00"
        Quand "emma@apiplatform.test" envoie une requête GET sur "{paris}"
        Alors le champ "status" vaut "full"
        Et le champ "seatsAvailable" vaut 0
        Et "alice@apiplatform.test" a 2 notifications de type "booking_confirmed"

    Scénario: Le surbooking est refusé
        Quand "david@apiplatform.test" envoie une requête POST sur "/api/bookings" avec le corps :
        """
        {"trip": "{paris}", "seatsBooked": 3}
        """
        Alors le code de réponse est 422
        Et le corps de la réponse contient "Il ne reste que 2 place"

    Scénario: Un conducteur ne peut pas réserver son propre trajet
        Quand "alice@apiplatform.test" envoie une requête POST sur "/api/bookings" avec le corps :
        """
        {"trip": "{paris}", "seatsBooked": 1}
        """
        Alors le code de réponse est 422

    Scénario: Un passager ne peut pas réserver deux fois le même trajet
        Quand "claire@apiplatform.test" envoie une requête POST sur "/api/bookings" avec le corps :
        """
        {"trip": "{paris}", "seatsBooked": 1}
        """
        Alors le code de réponse est 422

    Scénario: Un trajet complet n'accepte plus de réservation
        Quand "emma@apiplatform.test" envoie une requête GET sur "/api/trips?destination=Le%20Havre"
        Et je mémorise comme "havre" l'élément de la liste qui correspond à :
        | destination | Le Havre |
        Et "emma@apiplatform.test" envoie une requête POST sur "/api/bookings" avec le corps :
        """
        {"trip": "{havre}", "seatsBooked": 1}
        """
        Alors le code de réponse est 422
        Et le corps de la réponse contient "complet"

    Scénario: Annuler une réservation libère une place sur un trajet complet
        Quand "claire@apiplatform.test" envoie une requête GET sur "/api/trips?destination=Le%20Havre"
        Et je mémorise comme "havre" l'élément de la liste qui correspond à :
            | destination | Le Havre |
        Et "claire@apiplatform.test" envoie une requête GET sur "/api/bookings"
        Et je mémorise comme "réservation" l'élément de la liste qui correspond à :
            | trip.@id | {havre} |
        Et "claire@apiplatform.test" envoie une requête PATCH sur "{reservation}" avec le corps :
        """
        {"status": "cancelled"}
        """
        Alors le code de réponse est 200
        Quand "claire@apiplatform.test" envoie une requête GET sur "{havre}"
        Alors le champ "status" vaut "published"
        Et le champ "seatsAvailable" vaut 1
        Et "claire@apiplatform.test" a 1 notification de type "booking_cancelled"

    @lecture
    Plan du Scénario: Chacun ne voit que les réservations qui le concernent
        Quand "<utilisateur>" envoie une requête GET sur "/api/bookings"
        Alors le code de réponse est 200
        Et la liste contient <nombre> éléments

        Exemples:
            | utilisateur        | nombre |
            | claire@apiplatform.test | 3      |
            | david@apiplatform.test  | 3      |
            | emma@apiplatform.test   | 1      |
            | alice@apiplatform.test  | 5      |
            | bob@apiplatform.test    | 2      |
            | admin@apiplatform.test  | 7      |

