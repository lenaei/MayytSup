# MayttSup · Mayotte

Guide indépendant des démarches étudiantes. Ouvrir aperçu.html pour découvrir le site directement dans un navigateur.

## Lancer Laravel

Installer PHP 8.2 ou supérieur, avec les extensions requises par Laravel 12, et Composer 2. Depuis ce dossier, exécuter successivement :

    cp .env.example .env
    composer install
    php artisan key:generate
    touch database/database.sqlite
    php artisan migrate
    php artisan serve

Ouvrir http://localhost:8000. Pour un hébergement PHP, utiliser public/ comme racine web, activer la réécriture des URL vers public/index.php et autoriser Laravel à écrire dans storage et bootstrap/cache. Garder la clé du site privée.

Les fiches proviennent de resources/demarches.json. La vue se trouve dans resources/views/guide.blade.php. La progression est conservée dans le navigateur. L’aperçu HTML est une copie autonome de cette édition.

Les comptes nécessitent PHP avec PDO SQLite. Compléter les mentions de l’éditeur, de l’hébergeur et la notice de confidentialité dans resources/informations.json avant la publication.
