# language: fr
    Fonctionnalité: Paiement d'une réservation
        Pour régler un trajet
    En tant que passager
    Je veux payer en espèces ou par carte, sans pouvoir me déclarer payé moi-même

    Scénario: Le conducteur confirme un paiement en espèces
        Quand "alice@apiplatform.test" envoie une requête GET sur "/api/payments"
        Et je mémorise comme "paiement" l'élément de la liste qui correspond à :
            | method | cash    |
            | status | pending |
        Et "alice@apiplatform.test" envoie une requête PATCH sur "{paiement}" avec le corps :
        """
        {"status": "succeeded"}
        """
        Alors le code de réponse est 200
        Et le champ "status" vaut "succeeded"
        Et le champ "confirmedBy.firstName" vaut "Alice"
        # Claire avait déjà une notification lue dans les fixtures ; la passagère est prévenue, pas la conductrice.
        Et "claire@apiplatform.test" a 2 notifications de type "payment_confirmed"
        Et "alice@apiplatform.test" a 1 notification de type "payement_confirmed"

    Scénario: Le passager ne peut pas confirmer son propre paiement
        Quand "claire@apiplatform.test" envoie une requête GET sur "/api/payments" avec le corps :
        """
        {"status": "succeeded"}
        """
        Alors le code de réponse est 403

    Scénario: Un paiement par carte n'est confirmé que par un administrateur
        Quand "alice@apiplatform.test" envoie une requête GET sur "/api/payments"
        Et je mémorise comme "paiement" l'élément de la liste qui correspond à :
            | method | card    |
            | status | pending |
        Et "alice@apiplatform.test" envoie une requête PATCH sur "{paiement}" avec le corps :
        """
        {"status": "succeeded"}
        """
        Alors le code de réponse est 403
        Quand "admin@apiplatform.test" envoie une requête PATCH sur "{paiement}" avec le corps :
        """
        {"status": "succeeded"}
        """
        Alors le code de réponse est 200
        Et le champ "confirmedBy.firstName" vaut "Admin"
        Et "david@apiplatform.test" a 1 notification de type "payment_confirmed"
        Et "alice@apiplatform.test" a 2 notifications de type "payment_confirmed"

        Scénario: Le montant du paiement vient de la réservation
            Quand "claire@apiplatform.test" envoie une requête GET sur "/api/trips?destination=Le%20Havre"
            Et je mémorise comme "havre" l'élément de la liste qui correspond à :
                | destination | Le Havre |
            Et "claire@apiplatform.test" envoie une requête GET sur "/api/bookings"
            Et je mémorise comme "reservation" l'élément de la liste qui correspond à :
                | trip | {havre} |
            Et "claire@apiplatform.test" envoie une requête POST sur "/api/payments" avec le corps :
            """
            {"booking": "{reservation}", "method": "cash", "amount": "0.01", "status": "succeeded"}
            """
            Alors le code de réponse est 201
            Et le champ "amount" vaut "8.00"
            Et le champ "status" vaut "pending"



