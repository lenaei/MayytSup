# Consignes pour les agents MayttSup

## Projet

- L’application déployée est le projet Laravel dans `laravel/`.
- Les fichiers `app.py`, `page.html` et les aperçus à la racine sont des prototypes historiques. Ne pas les prendre pour la version de production.
- Le dépôt est `lenaei/MayytSup`, branche de travail `main`.
- L’interface est en français et doit rester responsive et accessible.

## Développement

- Lire `laravel/README.md` avant toute intervention sur l’application et `ops/realtime/README.md` avant toute intervention sur le relais temps réel.
- Travailler dans `laravel/` pour le site Laravel. Respecter les versions des ressources statiques générées avec `filemtime()` dans les vues.
- Ne jamais ajouter au dépôt `.env`, une base de données, des données de membres, des sauvegardes, des journaux, des clés SSH ou des secrets du relais.
- Le fichier `.env` de production et la base se trouvent uniquement sur le serveur. Ne pas les afficher, les copier dans le dépôt ni les remplacer lors d’un déploiement.
- Ne pas changer la configuration de production, lancer de migration ou supprimer des données sans demande explicite.
- Ne pas lancer de tests sauf si l’utilisateur les demande. Pour une modification JavaScript, `node --check` et `git diff --check` sont des vérifications légères possibles.

## Serveurs

- Site de production : `https://mayytsup.summumlauncher.com`.
- Hébergement du site : o2switch, application `~/mayytsup`, racine Web `~/mayytsup/public`.
- Relais du tchat : VPS OVH. Son service, sa configuration Caddy et ses paramètres sont décrits dans `ops/realtime/README.md`.
- Sur le poste déjà autorisé, les alias SSH configurés sont `o2switch` et `resovyr-vps`. Vérifier qu’ils existent avec `ssh -G o2switch` et `ssh -G resovyr-vps` avant de les utiliser. Les alias et clés d’un poste ne sont pas transférés par Git.
- Les clés privées restent dans le profil SSH local. Ne jamais les ajouter à un commit, une issue, un journal ou un message public. Un nouveau poste doit recevoir une clé autorisée par le propriétaire dans cPanel et OVH.

## Déploiement

- Déployer uniquement quand l’utilisateur le demande ou que son instruction persistante de déploiement s’applique clairement.
- Utiliser un transfert d’archive ciblé et une sauvegarde des fichiers remplacés. Ne pas cloner le dépôt dans `~/mayytsup` et ne pas utiliser `git pull` sur la production.
- Préserver `.env`, la base, les fichiers de stockage, les permissions et les caches de l’application. Recompiler le cache Blade après un changement de vue.
- Vérifier les fichiers servis en HTTPS après déploiement, puis contrôler `git status` et le commit distant.
- L’utilisateur préfère que les changements terminés soient commités et poussés sur `main`.
