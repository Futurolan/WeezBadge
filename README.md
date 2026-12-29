# WeezBadge

WeezBadge permet à des bénévoles de gérer les badges d'accès à un événement Weezevent : consulter, créer, importer, télécharger et supprimer des badges. Chacun se connecte avec son compte Google et ne voit que les catégories de badges qu'on lui a ouvertes.

Symfony 7.4 LTS, PHP 8.5, MariaDB 11.8, Bootstrap 5. Tout tourne dans Docker.

## Rôles

| Rôle | Droits |
| --- | --- |
| Utilisateur | Les catégories de badges choisies par un super admin |
| Admin | Toutes les catégories, et le choix de l'événement par défaut |
| Super admin | Tout, dont les utilisateurs, leurs droits et le jeton Weezevent |

Une personne doit être ajoutée dans **Administration > Utilisateurs** avant sa première connexion. Le compte `SUPER_ADMIN_EMAIL` est créé à sa première connexion.

## Développement

```bash
docker compose up -d --build
```

L'application répond sur <http://localhost:8100>. En développement et dans les tests, **un faux service remplace Weezevent** : aucun badge réel n'est lu, créé ou supprimé. Des liens sur la page de connexion permettent d'entrer sans compte Google.

Vérifications, identiques à celles de GitHub :

```bash
docker compose exec app vendor/bin/phpstan --memory-limit=1G
docker compose exec -e APP_ENV=test app php bin/console doctrine:migrations:migrate -n
docker compose exec -e APP_ENV=test app vendor/bin/phpunit
```

## Mise en production

Il faut un serveur avec Docker et Docker Compose, derrière un reverse proxy qui gère le HTTPS. WeezBadge n'a pas besoin de connaître son nom de domaine : il le lit dans les requêtes du proxy.

### 1. Préparer les accès

- **Google** : dans la [console Google Cloud](https://console.cloud.google.com/apis/credentials), ajoutez `https://VOTRE-DOMAINE/connect/google/check` aux URI de redirection autorisés de l'identifiant OAuth.
- **Weezevent** : clé API, identifiant et mot de passe de l'organisateur. Aucune adresse IP n'est à faire autoriser.

### 2. Configurer

```bash
git clone https://github.com/Futurolan/WeezBadge.git
```

```bash
cp .env.prod.example .env.prod.local && chmod 600 .env.prod.local
```

Remplissez `.env.prod.local`. Ce fichier contient les secrets : il est ignoré par Git et n'entre pas dans l'image Docker.

Dirigez le reverse proxy vers `APP_BIND:APP_PORT`. Il doit joindre l'application par un réseau privé et transmettre `Host`, `X-Forwarded-For` et `X-Forwarded-Proto`, sans quoi l'adresse de retour de la connexion Google est fausse. Exemple pour Nginx :

```nginx
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $remote_addr;
    proxy_set_header X-Forwarded-Proto https;
}
```

### 3. Reprendre la base de 2019

À faire **avant** le premier démarrage de l'application. Sautez cette étape pour une installation neuve.

```bash
docker compose -f compose.prod.yaml --env-file .env.prod.local up -d --wait db
```

```bash
zcat weezbadge.sql.gz | docker compose -f compose.prod.yaml --env-file .env.prod.local exec -T db sh -c 'mariadb -uweezbadge -p"$MARIADB_PASSWORD" weezbadge'
```

L'export doit contenir les tables sans instruction `CREATE DATABASE` ni `USE`. Gardez-le hors du dépôt Git : il contient des données personnelles.

### 4. Démarrer

```bash
docker compose -f compose.prod.yaml --env-file .env.prod.local up -d --build --wait
```

Les migrations de la base s'exécutent au démarrage. Connectez-vous ensuite avec le compte `SUPER_ADMIN_EMAIL`, ouvrez **Administration > Jeton Weezevent** pour renouveler le jeton, puis choisissez l'événement et sa catégorie de badges par défaut.

### Sauvegarder

```bash
docker compose -f compose.prod.yaml --env-file .env.prod.local exec -T db sh -c 'mariadb-dump --single-transaction -uweezbadge -p"$MARIADB_PASSWORD" weezbadge' > sauvegarde.sql
```

### Mettre à jour et revenir en arrière

Avant une mise à jour, faites une sauvegarde et notez la version en place (`git rev-parse HEAD`). Puis `git pull` et la commande de démarrage ci-dessus.

Pour revenir en arrière : `git checkout` de la version notée, restauration de la sauvegarde avec la commande de l'étape 3 (`cat` au lieu de `zcat` si le fichier n'est pas compressé), puis la commande de démarrage.

### Journaux

```bash
docker compose -f compose.prod.yaml --env-file .env.prod.local logs -f app
```

## API Weezevent

WeezBadge utilise l'ancienne API de Weezevent, dépréciée depuis le 30 novembre 2026 sans date d'arrêt annoncée. Tous les appels passent par l'interface `src/Weezevent/WeezeventClient.php` : c'est la seule partie à réécrire en cas de changement d'API.

- Le jeton dure un an. L'application le renouvelle quand Weezevent le refuse.
- Weezevent bloque pendant 30 minutes après 5 connexions échouées ou plus de 600 requêtes par minute. Les lectures sont donc gardées en mémoire 60 secondes.

## Licence

MIT, voir [LICENSE](LICENSE).
