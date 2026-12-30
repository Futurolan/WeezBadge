# WeezBadge

WeezBadge permet à des bénévoles de gérer les badges d'accès à un événement Weezevent : consulter, créer, importer, télécharger et supprimer des badges. Chacun se connecte avec son compte Google et ne voit que les catégories de badges qu'on lui a ouvertes.

Symfony 7.4 LTS, PHP 8.5, MariaDB 11.8, Bootstrap 5. Tout tourne dans Docker.

## Rôles

| Rôle | Droits |
| --- | --- |
| Utilisateur | Les catégories de badges choisies par un super admin |
| Admin | Toutes les catégories, le choix de l'événement par défaut et le journal |
| Super admin | Tout, dont les utilisateurs, leurs droits et le jeton Weezevent |

Une personne doit être ajoutée dans **Administration > Utilisateurs** avant sa première connexion. Le compte `SUPER_ADMIN_EMAIL` est créé à sa première connexion.

Un super admin peut supprimer un utilisateur, sauf lui-même et le compte `SUPER_ADMIN_EMAIL`. L'accès est coupé immédiatement, même si la personne est connectée.

## Journal

**Administration > Journal** montre les actions de tous les utilisateurs : connexions, badges (création, import, modification, envoi par e-mail, téléchargement, suppression), utilisateurs et droits, réglages. Les actions refusées par Weezevent y figurent aussi, avec leur erreur. Les consultations de pages n'y sont pas.

Les entrées restent lisibles après la suppression d'un utilisateur. Elles contiennent des noms et des e-mails, jamais de clé ni de jeton, et sont effacées après 12 mois. Pour ajouter une action, voir `src/Journal`.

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

Le serveur n'a besoin que de Docker et de deux fichiers, `compose.yaml` et `.env`. Le code n'y est pas copié : à chaque release, GitHub lance les tests, puis publie une image prête à l'emploi (pour serveur x86-64) sur `ghcr.io/futurolan/weezbadge`.

Le HTTPS est géré par un reverse proxy. WeezBadge n'a pas besoin de connaître son nom de domaine : il le lit dans les requêtes du proxy.

### 1. Récupérer les deux fichiers

Dans un dossier vide du serveur :

```bash
curl -fsSLO https://raw.githubusercontent.com/Futurolan/WeezBadge/master/deploy/compose.yaml
```

```bash
curl -fsSL https://raw.githubusercontent.com/Futurolan/WeezBadge/master/deploy/.env.example -o .env && chmod 600 .env
```

Remplissez `.env`. Il contient les secrets : ne le mettez jamais dans Git.

L'adresse `https://VOTRE-DOMAINE/connect/google/check` doit figurer parmi les URI de redirection autorisés de l'identifiant OAuth, dans la [console Google Cloud](https://console.cloud.google.com/apis/credentials).

Dirigez le reverse proxy vers le port `APP_PORT` de ce serveur. Il doit transmettre `Host`, `X-Forwarded-For` et `X-Forwarded-Proto`, sans quoi l'adresse de retour de la connexion Google est fausse.

Le port est ouvert sur toutes les interfaces du serveur, en HTTP. **N'autorisez que l'adresse du reverse proxy à le joindre**, dans le pare-feu du réseau ou de l'hébergeur. Attention : Docker contourne les règles `ufw` du serveur ; sur le serveur lui-même, la règle se place dans la chaîne `DOCKER-USER`.

### 2. Reprendre la base de 2019

À faire **avant** le premier démarrage de l'application. Sautez cette étape pour une installation neuve.

```bash
docker compose up -d --wait db
```

```bash
zcat weezbadge.sql.gz | docker compose exec -T db sh -c 'mariadb -uweezbadge -p"$MARIADB_PASSWORD" weezbadge'
```

L'export contient des données personnelles : effacez-le du serveur une fois la reprise vérifiée.

### 3. Démarrer

```bash
docker compose up -d --wait
```

Les migrations de la base s'exécutent au démarrage. Connectez-vous avec le compte `SUPER_ADMIN_EMAIL`, ouvrez **Administration > Jeton Weezevent** pour renouveler le jeton, puis choisissez l'événement et sa catégorie de badges par défaut.

### Sauvegarder

```bash
docker compose exec -T db sh -c 'mariadb-dump --single-transaction -uweezbadge -p"$MARIADB_PASSWORD" weezbadge' | gzip > sauvegarde.sql.gz
```

### Publier une version

1. Fusionnez les changements dans `master`.
2. Sur GitHub, ouvrez [une nouvelle release](https://github.com/Futurolan/WeezBadge/releases/new).
3. Créez un tag du type `2.0.0` sur `master`, décrivez les changements, puis publiez.

GitHub lance les tests et publie l'image sous ce numéro et sous `latest`, en quelques minutes. Le numéro est inscrit dans l'image et s'affiche en bas des pages. Une préversion (« pre-release ») ne remplace pas `latest`.

**La toute première fois**, le paquet peut être créé en privé. Un administrateur de l'organisation Futurolan le rend public dans [ses paramètres](https://github.com/orgs/Futurolan/packages/container/weezbadge/settings), rubrique « Danger Zone ». Il ne contient aucun secret.

### Mettre à jour le serveur

Faites une sauvegarde, puis :

```bash
docker compose pull && docker compose up -d --wait
```

### Revenir en arrière

Mettez le numéro de la version voulue, par exemple `2.0.0`, dans `WEEZBADGE_VERSION` du fichier `.env`, puis lancez `docker compose up -d --wait`.

Si la mise à jour avait modifié la base, arrêtez d'abord l'application avec `docker compose stop app`, puis restaurez la sauvegarde avec la commande de l'étape 2.

### Journaux techniques

```bash
docker compose logs -f app
```

## API Weezevent

WeezBadge utilise l'ancienne API de Weezevent, dépréciée depuis le 30 novembre 2026 sans date d'arrêt annoncée. Tous les appels passent par l'interface `src/Weezevent/WeezeventClient.php` : c'est la seule partie à réécrire en cas de changement d'API.

- Le jeton dure un an. L'application le renouvelle quand Weezevent le refuse.
- Weezevent bloque pendant 30 minutes après 5 connexions échouées ou plus de 600 requêtes par minute. Les lectures sont donc gardées en cache et partagées entre tous les utilisateurs.

| Donnée | Durée du cache | Vidé par WeezBadge |
|---|---|---|
| Badges d'une catégorie | 2 minutes | création, modification, suppression d'un badge |
| Catégories et compteurs | 2 minutes | création, suppression d'un badge |
| Nom et dates des événements | 1 heure | choix de la catégorie par défaut |

Le bouton « Actualiser » relit Weezevent tout de suite. Le lien d'un PDF et le formulaire de modification ne passent pas par le cache. Le cache est stocké en fichiers dans le conteneur (`var/share`) : il repart de zéro à chaque mise à jour, et les fichiers expirés, qui contiennent des noms et des e-mails, sont effacés toutes les 10 minutes.

## Licence

MIT, voir [LICENSE](LICENSE).
