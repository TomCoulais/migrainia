#!/usr/bin/env bash
# Met à jour Migrainia sur le serveur (depuis le PC de développement) : ./deploy/deploy.sh
#  - compile les assets web,
#  - envoie le code dans /srv/migrainia (sans toucher à .env, à la base ni aux fichiers stockés),
#  - installe les dépendances, applique les migrations, remet les caches à jour.
# Pas besoin de sudo : /srv/migrainia appartient à l'utilisateur, et "php artisan serve"
# relit le code à chaque requête (pas de redémarrage du service).
set -euo pipefail
cd "$(dirname "$0")/.."

HOST="${HOST:-local-serv}"
SSH="${SSH:-ssh.exe}"           # ssh.exe : utilise la config SSH de Windows (WSL)
APP_DIR="${APP_DIR:-/srv/migrainia}"

echo "==> Tests"
php artisan test --compact

echo "==> Assets"
npm run build

echo "==> Envoi vers $HOST:$APP_DIR"
tar czf - \
    --exclude=./vendor --exclude=./node_modules --exclude=./mobile \
    --exclude=./.env --exclude=./database/database.sqlite --exclude=./public/hot \
    --exclude='./storage/*' --exclude=./Acceuil.png --exclude=./Calendrier.png \
    --exclude='./bootstrap/cache/*.php' --exclude=./.git --exclude=./CLAUDE.md \
    . | "$SSH" "$HOST" "tar xzf - -C '$APP_DIR'"

echo "==> Mise à jour sur le serveur"
"$SSH" "$HOST" "set -e; cd '$APP_DIR'
    composer install --no-dev --optimize-autoloader --no-interaction --quiet
    php artisan migrate --force
    php artisan optimize
    systemctl is-active migrainia
    for i in 1 2 3 4 5; do
        code=\$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8080/up)
        [ \"\$code\" = 200 ] && break
        sleep 2
    done
    echo \"santé : \$code\""
