# language: fr
    @lecture
    Fonctionnalité: Authentification
        Pour protéger l'API
        En tant que système
        Je veux n'autoriser que les comptes valides et actifs

    Scénario: Un utilisateur actif obtient un jeton
        Quand "alice@apiplatform.test" se connecte avec le mot de passe "password"
        Alors le code de réponse est 200

    Scénario: Un mauvais mot de passe est refusé
        Quand "alice@apiplatform.test" se connecte avec le mot de passe "incorrect"
        Alors le code de réponse est 401

    Scénario: un compte bannie ne peut pas se connecter
        Quand "banned@apiplatform.test" se connecte avec le mot de passe "password"
        Alors le code de réponse est 401

    Scénario: L'API exige un jeton
        Quand un visiteur envoie une requête GET sur "/api/trips"
        Alors le code de réponse est 401



