# Relais temps réel MayttSup

Laravel stocke les conversations, contrôle les accès et fournit les messages à l’interface. Le VPS OVH relaie un signal de rafraîchissement sans texte de conversation. Un client qui revient en ligne recharge son état depuis Laravel.

## Installation

1. Installer `relay.py` dans `/opt/mayytsup-realtime/` et `mayytsup-realtime.service` dans `/etc/systemd/system/`.
2. Créer `/etc/mayytsup-realtime/relay.env` en mode `0600`, propriété de root. Y renseigner `CHAT_RELAY_SIGNING_KEY` et `CHAT_RELAY_PUBLISH_KEY`. Générer deux clés distinctes de 32 octets aléatoires et encoder chacune sur 64 caractères hexadécimaux. Transférer les deux valeurs dans le `.env` privé de Laravel en conservant sa copie de sauvegarde en mode `0600`. Renseigner `CHAT_RELAY_URL=https://realtime.summumlauncher.com/mayytsup`.
3. Vérifier l’unité avec `systemd-analyze verify /etc/systemd/system/mayytsup-realtime.service`, exécuter `systemctl daemon-reload` puis `systemctl enable --now mayytsup-realtime.service`. `curl -fsS http://127.0.0.1:18781/healthz` doit renvoyer `ok`.
4. Installer `mayytsup-chat.caddy` et `mayytsup-log.caddy` dans `/etc/caddy/summum-sites/`. Sauvegarder `/etc/caddy/summum-sites/realtime.caddy` et ajouter `import /etc/caddy/summum-sites/mayytsup-chat.caddy` dans le bloc `realtime.summumlauncher.com`. L’import route uniquement le préfixe `/mayytsup/`.
5. Sauvegarder `/etc/caddy/Caddyfile` et ajouter `import /etc/caddy/summum-sites/mayytsup-log.caddy` dans son bloc d’options globales. Le filtre conserve le format JSON et masque la valeur de `token` dans le champ d’URI des journaux pour le chemin d’abonnement MayttSup. Valider la configuration avec `caddy validate --config /etc/caddy/Caddyfile` avant `systemctl reload caddy`.
6. Vérifier `curl -fsS https://realtime.summumlauncher.com/mayytsup/healthz` ainsi qu’une publication et sa réception par deux canaux de test. Activer le chat dans Laravel après ces vérifications.

Le relais écoute sur la boucle locale. Caddy fournit HTTPS et maintient les réponses SSE ouvertes. Garder les journaux d’accès désactivés pour ces chemins, car l’URL d’abonnement contient un jeton temporaire.

## Abonnement et publication

- `GET /v1/events?token=<claims>.<signature>` accepte l’origine `https://mayytsup.summumlauncher.com`. La première partie est l’objet JSON `{"v":1,"channel":"member:123","exp":1760000000}` encodé en Base64 URL sans remplissage. La seconde partie est la signature HMAC-SHA256 de cette chaîne encodée, calculée avec la clé de signature, puis encodée en Base64 URL sans remplissage. Le relais accepte les canaux `admin`, `staff` et `member:<id>`. La valeur `exp` est exprimée en secondes Unix. Le relais accepte au plus 120 secondes restantes et ferme le flux à l’expiration.
- `POST /v1/publish` reçoit la clé de publication dans `Authorization: Bearer …` et un JSON `{"channels":["member:123","admin","staff"]}`. Laravel publie les changements de l’assistance sur les trois canaux et ceux d’une conversation privée sur `member:<id>` et `admin`. Le relais renvoie `204` et déclenche un événement SSE `update` dont la donnée est `{}`. Il peut regrouper des rafraîchissements rapprochés et ne conserve aucun historique.

Pour retirer ce déploiement, couper le chat dans Laravel, retirer les imports `mayytsup-chat.caddy` et `mayytsup-log.caddy` et recharger Caddy après validation. Arrêter et désactiver l’unité `mayytsup-realtime.service`.
