# HelviHotel V2

Nouvelle version de l'application HelviHotel, développée avec une architecture indépendante de la V1.

## 1. Architecture technique

- Backend : PHP natif, architecture REST, PDO
- Frontend : Ionic / Angular / TypeScript
- Base de données : MariaDB / MySQL
- Serveur local : WampServer / Apache
- Gestion des dépendances PHP : Composer
- Versionnement : Git

## 2. Structure du projet

- `backend/` : API PHP, authentification, sécurité et logique métier
- `frontend/` : application Ionic / Angular
- `database/` : scripts SQL d'installation et migrations
- `documentation/` : documentation technique et décisions d'architecture

## 3. Emplacement du projet

Le code source complet de HelviHotel V2 est conservé dans :

`F:\01_Helvitech\Projets_Clients\Helvi_Hotel Project\HelviHotel-V2\`

Le projet est indépendant du répertoire `www` de WampServer.

WampServer fournit uniquement l'environnement local d'exécution :
- Apache
- PHP
- MariaDB

Apache accède au backend via une configuration VirtualHost pointant vers le répertoire public du backend.

## 4. Environnements

- Développement : environnement local indépendant
- Préproduction : environnement de validation indépendant
- Production : environnement client

Chaque environnement possède sa propre configuration et ses propres identifiants.

## 5. Sécurité et configuration

- Aucun identifiant ou secret ne doit être versionné dans Git.
- Les configurations sensibles sont propres à chaque environnement.
- Les mots de passe sont stockés sous forme de hash sécurisé.
- L'authentification et les autorisations sont contrôlées côté serveur.
- Les accès aux données sont limités selon l'entreprise, l'hôtel et le rôle de l'utilisateur.

## 6. Indépendance de la V1

La V2 est développée indépendamment de la V1.

- La V1 reste intacte pendant le développement.
- Aucun changement ne doit être effectué sur la production pendant le développement et la validation de la V2.
- La migration vers la V2 fera l'objet d'une procédure distincte et contrôlée.
