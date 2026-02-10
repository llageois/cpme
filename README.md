# Test technique CPME – Symfony 7.4 (LTS) + Angular (Node.js 24)

## Implémentation (attendus)
- **Angular prioritaire**
- UI simple (aucun design attendu)
- Gestion basique des erreurs
- 👉 Une implémentation via **Twig + Symfony UX** est acceptée si clairement justifiée

## Objectif
Construire un mini module “Demandes / Tickets” d’un CRM multi-entités (National, UR, UT) avec :
- API CRUD Tickets
- RBAC multi-entités (périmètre National / UR / UT)
- Traçabilité (AuditLog)
- Import CSV Contacts (idempotent)
- Exercice sécurité SQL injection (à corriger)
- Tests minimum

## Récupération des packages
cd api
composer install
cd ../web
npm install
cd ../webangular
npm install

## Démarrage
Pré-requis : Docker

```bash
docker compose up --build
```

- API : http://localhost:8000
- Front Vite : http://localhost:5173
- Front Angular : http://localhost:5174

## Comptes seed (créés automatiquement)
- admin@cpme.test / admin123  → NATIONAL_ADMIN (entity NATIONAL)
- ur@cpme.test / ur123        → UR_MANAGER (entity UR 11)
- ut@cpme.test / ut123        → UT_MANAGER (entity UT 1101)
- user@cpme.test / user123    → UT_USER (entity UT 1101)

## Endpoints (API)
- POST /auth/login
- GET /auth/me
- GET /tickets
- POST /tickets
- GET /tickets/{id}
- PATCH /tickets/{id}
- GET /tickets/search?q=...  ❌ volontairement vulnérable SQLi
- POST /imports/contacts (multipart CSV)

## Exercice sécurité (SQL injection)
L’endpoint `/tickets/search` est volontairement vulnérable.
Attendu :
- identifier la vulnérabilité
- corriger (requête paramétrée / QueryBuilder DBAL)
- ajouter 1 test nominal et 1 test “tentative injection”

## RBAC (règles cibles)
À implémenter dans `api/src/Service/Rbac.php` :
- NATIONAL_ADMIN : accès à tout
- UR_MANAGER : accès UR + UT enfants
- UT_MANAGER : accès UT
- UT_USER : accès aux tickets créés par lui + tickets de son UT en `visibility="UT"`

Bonus : `is_sensitive=true` lisible uniquement par managers.

## Traçabilité (AuditLog)
À chaque CREATE/UPDATE, écrire un audit avec :
- who : user_id, role, actor_entity_id
- what : action (CREATE/UPDATE)
- resource : Ticket + id
- details : diff JSON minimal

## Où coder (TODO)
- `api/src/Service/Rbac.php`
- `api/src/Service/Audit.php` (si vous voulez enrichir)
- `api/src/Controller/TicketController.php` (appliquer RBAC sur list et search)
- `api/tests` (tests)

## Livrables
- code + README complété (décisions, limites)
- commandes de run
- tests qui passent
