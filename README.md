# HelviHotel V2

Nouvelle version de l'application HelviHotel.

## Architecture

- Backend : PHP natif, PDO
- Frontend : Ionic / Angular
- Base de données : MySQL / MariaDB
- Serveur local : WAMP / Apache
- Gestion des dépendances PHP : Composer
- Versionnement : Git

## Structure

- backend/ : API et logique métier PHP
- frontend/ : application Ionic / Angular
- database/ : scripts SQL d'installation
- documentation/ : documentation technique

## Environnements

- Développement : local
- Préproduction : environnement de validation indépendant
- Production : environnement client existant

## Important

La V2 est développée indépendamment de la V1.
Aucun changement ne doit être effectué sur la production
pendant le développement et la validation de la V2.
