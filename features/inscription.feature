# language: fr
    Fonctionnalité: Inscription
        Pour utiliser l'application
        En tant que visiteur
        Je veux créer un compte sans pouvoir m'attribuer de privilèges

    Scénario: Un visiteur crée un compte puis se connecte
        Quand un visiteur envoie une requête POST sur "/api/users" avec le corps :
        """
        {"firstName": "Léa", "lastName": "Bernard", "email": "lea@apiplatform.test", "plainPassword": "motdepasse123"}
        """
        Alors le code de réponse est 201
        Et le champ "firstName" vaut "Léa"
        Et le champ "password" est absent
        Et le champ "roles" est absent
        Quand "lea@apiplatform.test" se connecte avec le mot de passe "motdepasse123"
        Alors le code de réponse est 200

    Scénario: Un compte ne peut pas s'attribuer le rôle administrateur
        Quand un visiteur envoie une requête POST sur "/api/users" avec le corps :
        """
        {"firstName": "Pirate", "lastName": "Test", "email": "pirate@apiplatform.test", "plainPassword": "motdepasse123", "roles": ["ROLE_ADMIN"]}
        """
        Alors le code de réponse est 201
        Quand "pirate@apiplatform.test" se connecte avec le mot de passe "motdepasse123"
        Et "pirate@apiplatform.test" envoie une requête GET sur "/api/users"
        Alors le code de réponse est 403

    Scénario: Deux comptes ne peuvent pas partager le même email
        Quand un visiteur envoie une requête POST sur "/api/users" avec le corps :
        """
        {"firstName": "Doublon", "lastName": "Test", "email": "alice@apiplatform.test", "plainPassword": "motdepasse123"}
        """
        Alors le code de réponse est 422
