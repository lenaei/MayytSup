# MayttSup · Guide étudiant pour Mayotte

Application Laravel 12 développée et déployée depuis ce dossier. L’aperçu HTML et l’ancien prototype à la racine du dépôt restent disponibles pour consultation.

| Dossier | Rôle |
| --- | --- |
| `app/Http/Controllers` | Guide, comptes et pages d’information |
| `app/Guide` | Catalogue des démarches et calcul des échéances |
| `app/Models` et `database/migrations` | Comptes, calendrier, sessions, suivi et cache dans la base MayttSup |
| `resources` | Vues Blade, fiches et textes éditoriaux versionnés |
| `routes` | URLs publiques, routes de compte et sauvegarde du suivi |
| `public` | Point d’entrée Web et ressources statiques |

## Développement

Utiliser PHP 8.2 ou supérieur avec PDO SQLite, GD (JPEG, PNG et WebP) et Composer 2. Depuis ce dossier, copier `.env.example` vers `.env`, puis créer un fichier vide `database/database.sqlite`.

```sh
composer install
php artisan key:generate
php artisan migrate
php artisan serve
```

Le site s’ouvre sur [localhost:8000](http://localhost:8000). Après connexion, [Mon suivi](http://localhost:8000/suivi) affiche la progression du compte. Les statuts et les cases cochées sont enregistrés en base et accessibles depuis les autres appareils du compte.

Lors d’une modification des conditions d’utilisation, mettre à jour leur texte dans `resources/informations.json` et leur date de version dans `config/mayytsup.php`. Les nouveaux comptes enregistrent la version acceptée et la date d’acceptation.

## Calendrier des démarches

Depuis le serveur, créer le premier compte administrateur en remplaçant `pseudo` par l’identifiant choisi. La commande demande le mot de passe sans l’afficher. Pour attribuer le rôle à un compte existant, lancer la commande sans `--create`. Pour lui retirer le rôle, utiliser `--revoke`.

```sh
php artisan mayytsup:grant-calendar-admin pseudo --create
```

Le lien « Calendrier des démarches » apparaît dans le menu du compte autorisé. Chaque démarche peut avoir une date fixe ou une échéance calculée depuis son ouverture ou la réalisation d’une autre démarche. Les dates de réalisation sont calculées dans le fuseau de Mayotte. Une échéance calculée à partir d’une réalisation apparaît lorsqu’une date est enregistrée sur le compte.

Le menu « Membres » permet aux administrateurs de consulter les comptes, de modifier le pseudo et l’adresse e-mail, de suspendre ou réactiver un compte et de modérer ses images. Une suspension coupe l’accès au compte et conserve le suivi. La suppression définitive retire le compte, ses images et son suivi. Les comptes administrateurs sont protégés dans cette interface.

## Accès aux comptes

L’adresse e-mail est requise à l’inscription et sert d’identifiant. Les anciens comptes qui n’en ont aucune peuvent encore utiliser leur pseudo depuis le volet de connexion dédié, puis ajouter une adresse dans Mon profil. L’adresse doit rester renseignée après cet ajout.

Le lien « Mot de passe oublié ? » envoie un lien valable 30 minutes. Après réinitialisation, les sessions précédentes sont révoquées. En local, `MAIL_MAILER=log` permet de tester l’envoi dans les journaux. En production, configurer `APP_URL` en HTTPS, `MAIL_MAILER=smtp`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` et `MAIL_FROM_ADDRESS`, puis reconstruire le cache de configuration.

## Tchat et formules à vie

Le tchat est privé entre le membre et l’équipe. Chaque compte sans formule peut envoyer un premier message et lire les réponses de l’équipe. Les deux formules donnent accès au tchat en illimité. Les conversations « Suivi complet » apparaissent en tête de la liste de l’équipe.

Depuis une fiche dans « Membres », le bouton « Envoyer un message » ouvre un fil privé entre le membre et les administrateurs. Le membre retrouve ce fil dans « Messages privés » et peut y répondre. Un administrateur peut supprimer les messages qu’il a envoyés en privé ou dans l’assistance.

Depuis « Membres », les administrateurs peuvent offrir, changer ou retirer une formule et attribuer le rôle de modérateur. Les tarifs sont des paiements uniques de 0,99 € ou 4,99 €, avec un surclassement de 4,00 €. L’activation se fait manuellement depuis la fiche du membre.

Activer la fonctionnalité avec `CHAT_ENABLED=true`. En production, renseigner `CHAT_RELAY_URL`, `CHAT_RELAY_SIGNING_KEY` et `CHAT_RELAY_PUBLISH_KEY`, puis reconstruire le cache de configuration. Le relais OVH ne reçoit que des signaux de mise à jour. Les messages restent dans la base MayttSup. La configuration du relais se trouve dans `../ops/realtime`.

## Hébergement o2switch

Le sous-domaine temporaire est `mayytsup.summumlauncher.com`. Sur o2switch, son dossier d’application est `~/mayytsup` et sa racine Web est `~/mayytsup/public`. Le compte cPanel héberge aussi Summum. MayttSup dispose d’une base MariaDB et d’un utilisateur SQL propres au projet, avec des droits limités à cette base. Le site utilise le fichier `.env` privé du serveur.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://mayytsup.summumlauncher.com
APP_LOCALE=fr
APP_FALLBACK_LOCALE=fr
DB_CONNECTION=mariadb
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=
SESSION_DRIVER=database
SESSION_COOKIE=mayytsup_session
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
CACHE_PREFIX=mayytsup_cache_
QUEUE_CONNECTION=sync
REGISTRATION_OPEN=true
MAYYTSUP_CONTACT_EMAIL=contact@summumlauncher.com
MAYYTSUP_HOST_NAME=o2switch
MAYYTSUP_HOST_ADDRESS="Chemin des Pardiaux, 63000 Clermont-Ferrand, France"
MAYYTSUP_HOST_PHONE="+33 4 44 44 60 40"
```

S’assurer que PHP peut écrire dans `storage` et `bootstrap/cache`, puis exécuter les commandes suivantes depuis la racine de Laravel.

```sh
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php artisan key:generate --force
php artisan migrate --force
php artisan optimize
```

Générer la clé uniquement à la première installation. Pour une mise à jour, conserver `.env`, sauvegarder la base avant les migrations et reconstruire les caches de configuration, de routes et de vues avec `php artisan optimize`. Activer et tester HTTPS avant de permettre une connexion. Après un changement de `REGISTRATION_OPEN`, relancer `php artisan config:cache`.

Sur o2switch, le renouvellement du certificat MayttSup est programmé dans le cron du compte cPanel. Ses scripts et clés sont stockés dans `~/mayytsup/.acme`. Sur un nouvel hébergeur, configurer un certificat pour le nouveau domaine et retirer la tâche de renouvellement de l’ancien hébergement après le basculement.

## Déménager MayttSup

1. Préparer la version déployée sur le nouvel hébergeur avec PHP 8.2 ou supérieur, les extensions `pdo_mysql` et GD (JPEG, PNG et WebP), Composer et une base MariaDB vide. Configurer la racine Web sur `public`, l’envoi des routes dynamiques vers `public/index.php` et le HTTPS du nouveau domaine. Sur Apache, le fichier `public/.htaccess` configure le routage. Sur un autre serveur Web, configurer la règle équivalente.
2. Pour l’export final, placer le site source en maintenance avec `php artisan down` pour suspendre les écritures jusqu’à la bascule. Exporter sa base et conserver une copie privée de `APP_KEY`. L’export inclut les comptes, leurs mots de passe hachés, les rôles, le suivi, le calendrier et l’historique des migrations. Les tables de sessions et de cache sont restaurées vides.
3. Importer le fichier SQL dans la base de destination. Copier aussi les dossiers privés `storage/app/private/profile-banners` et `storage/app/private/profile-avatars` à l’identique s’ils existent, afin de conserver les images associées aux comptes. Renseigner le nouveau domaine dans `APP_URL`, conserver la même `APP_KEY` et régler les nouveaux identifiants SQL dans `.env`. Mettre à jour `MAYYTSUP_CONTACT_EMAIL` et `MAYYTSUP_HOST_*`. Utiliser les sources et `composer.lock` de la version déployée. Si la destination contient un cache de configuration, le vider avec `php artisan config:clear`. Exécuter ensuite `php artisan migrate --force` et `php artisan optimize`.
4. Vérifier le certificat, la page `/up`, la connexion, le suivi et le calendrier avant de basculer le trafic. Si la bascule est annulée, rétablir l’accès au site source avec `php artisan up`. Après la bascule, les utilisateurs se reconnectent avec leurs identifiants habituels pour retrouver leur suivi.

Exécuter ces commandes sur les serveurs concernés, en remplaçant les quatre noms de base et d’utilisateur par ceux des environnements source et destination. Le mot de passe est demandé au lancement. Garder le fichier SQL dans un dossier privé, hors de `public` et du dépôt.

```sh
umask 077
base_source=compte_mayytsup
mariadb-dump --user=utilisateur_source --password \
  --single-transaction --quick --no-tablespaces --skip-add-drop-table \
  --ignore-table-data="$base_source.sessions" \
  --ignore-table-data="$base_source.cache" \
  --ignore-table-data="$base_source.cache_locks" \
  "$base_source" > mayytsup.sql

# Après transfert privé du fichier sur le nouvel hébergeur
mariadb --user=utilisateur_destination --password base_destination < mayytsup.sql
```
