#!/bin/sh
# Déploiement de l'infrastructure du site Célestin seulement.
# Célestin Core est déployé depuis ce dépôt ; autres extensions administrées dans WordPress.
# Ne touche pas à Factify, DEPRAT, ubuntu-edge ou leurs volumes.
set -eu
umask 077
cd "${1:?Chemin du site requis}"
tested_sha=${2:?SHA GitHub requis}

test "$(git branch --show-current)" = "main" || { echo "Le checkout serveur doit être sur main." >&2; exit 1; }
test -z "$(git status --porcelain --untracked-files=no)" || { echo "Fichiers suivis modifiés localement." >&2; exit 1; }

git fetch origin main
head=$(git rev-parse origin/main)
if [ "$head" != "$tested_sha" ]; then
  echo "Un commit plus récent existe, déploiement précédent ignoré."
  exit 0
fi
git merge --ff-only "$tested_sha"
test "$(git rev-parse HEAD)" = "$tested_sha"

sh scripts/ensure-wordpress-secrets.sh "$PWD"
# Appliquer durablement la limite de téléversement au seul vhost Célestin.
sh scripts/enable-celestin-proxy-uploads.sh
docker network inspect celestin_proxy >/dev/null 2>&1 || docker network create celestin_proxy >/dev/null
compose() { docker compose -p celestin -f compose.yml "$@"; }
compose config --quiet

# Recrée uniquement le conteneur WordPress afin de supprimer le bind-mount
# du MU-plugin obsolète. Ne supprime PAS les volumes persistants.
compose up -d --build --no-deps --force-recreate wordpress
# Recover the plugin before checking WordPress health: broken PHP otherwise prevents recovery.
compose exec -T wordpress mkdir -p /var/www/html/wp-content/plugins/celestin-core
tar -C celestin-core -cf - . | compose exec -T wordpress tar -C /var/www/html/wp-content/plugins/celestin-core -xf -
compose exec -T wordpress sh -c 'chown -R www-data:www-data /var/www/html/wp-content/plugins/celestin-core'
compose exec -T wordpress php -l /var/www/html/wp-content/plugins/celestin-core/includes/drafts.php
compose restart wordpress
if ! compose up -d --wait --wait-timeout 240; then
  compose ps >&2 || true
  compose logs --tail=60 web wordpress db >&2 || true
  exit 1
fi

# Un fichier laissé dans le volume persistant peut subsister après retrait du montage.
# Conserver la copie à l'écart de mu-plugins : aucun effacement de données.
compose exec -T wordpress sh -c '
set -eu
legacy=/var/www/html/wp-content/mu-plugins/celestin-site.php
if test -f "$legacy"; then
  mkdir -p /var/www/html/wp-content/celestin-legacy-backups
  cp "$legacy" /var/www/html/wp-content/celestin-legacy-backups/celestin-site-avant-wp-pusher.php.bak
  rm "$legacy"
  echo "Module Célestin archivé et désactivé."
fi
test ! -e "$legacy"
'
compose exec -T wordpress php -r 'require "/var/www/html/wp-load.php"; if (function_exists("cel_initialize_site")) { fwrite(STDERR,"Ancien module toujours actif\n"); exit(1); } echo "Ancien module Célestin désactivé ; installation WP Pusher possible.\n";'
# Déploiement de la seule extension Célestin Core depuis le dépôt versionné.
# Aucun autre plugin, thème, donnée ou volume n'est modifié.

compose exec -T wordpress php -r '
require "/var/www/html/wp-load.php";
require_once ABSPATH . "wp-admin/includes/plugin.php";
$plugin = "celestin-core/celestin-core.php";
if (!is_plugin_active($plugin)) {
  $result = activate_plugin($plugin);
  if (is_wp_error($result)) { fwrite(STDERR, $result->get_error_message()."\n"); exit(1); }
}
if (!class_exists("Celestin_Home")) { fwrite(STDERR, "Accueil Célestin indisponible\n"); exit(1); }
echo "Célestin Core activé, accueil personnalisé disponible.\n";
'
compose exec -T web wget -q -O /dev/null http://127.0.0.1:8080/wp-admin/install.php

# Actualise uniquement le pont Codex local installé selon le README.
bridge_source="$PWD/scripts/codex-proofread-bridge.py"
bridge_installed=/usr/local/lib/celestin/codex-proofread-bridge.py
if compose exec -T wordpress php -r 'exit(trim((string)getenv("CELESTIN_CODEX_PROOFREAD_URL")) === "" ? 1 : 0);'; then
  bridge_exec=$(systemctl show --property=ExecStart --value celestin-codex.service 2>/dev/null || true)
  bridge_admin() {
    if [ "$(id -u)" -eq 0 ]; then
      "$@"
    else
      sudo -n "$@"
    fi
  }
  case "$bridge_exec" in
    *"$bridge_installed "*|*"$bridge_installed;"*)
      if bridge_admin install -m 755 "$bridge_source" "$bridge_installed" &&
         bridge_admin systemctl restart celestin-codex.service &&
         systemctl is-active --quiet celestin-codex.service; then
        echo "Pont Codex local actualisé et redémarré."
      else
        echo "Pont Codex local : actualisation ou redémarrage impossible avec le compte de déploiement." >&2
      fi
      ;;
    *"$bridge_source "*|*"$bridge_source;"*)
      if bridge_admin systemctl restart celestin-codex.service &&
         systemctl is-active --quiet celestin-codex.service; then
        echo "Pont Codex local redémarré depuis le dépôt."
      else
        echo "Pont Codex local : redémarrage impossible avec le compte de déploiement." >&2
      fi
      ;;
    *)
      echo "Pont Codex configuré, service local celestin-codex non reconnu. Version du pont à vérifier." >&2
      ;;
  esac
else
  echo "WordPress utilise la connexion directe pour la relecture Codex."
fi

# Vérification sans mutation de l'infrastructure partagée.
compose ps
echo "Infrastructure Célestin opérationnelle. Volumes WordPress et Factify conservés. Module Docker retiré."

# Announce only explicitly classified reviewer releases, after successful production deployment.
# No public endpoint, no release generated by a routine technical push.
compose exec -T wordpress php -r '
require "/var/www/html/wp-load.php";
try {
  $manifest=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
  $result=Celestin_Review_Versions::apply_deployed_release($manifest);
  echo wp_json_encode($result,JSON_UNESCAPED_UNICODE)."\n";
} catch (Throwable $e) {
  fwrite(STDERR,"Publication de version relecteur : ".$e->getMessage()."\n");
  exit(1);
}
' < celestin-core/reviewer-release.json
