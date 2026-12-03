#!/usr/bin/env bash
# Installation de Migrainia sur un serveur Debian/Ubuntu (à lancer UNE fois avec sudo).
#   sudo bash /srv/migrainia/deploy/install-server.sh
#
# - Installe PHP + Composer.
# - Range l'application dans /srv/migrainia (FHS : données des services du serveur),
#   propriété de l'utilisateur qui lance sudo (déploiements suivants sans sudo).
# - Crée le service systemd "migrainia" (démarre au boot, port 8080).
set -euo pipefail

APP_USER="${SUDO_USER:-$(whoami)}"
APP_HOME="$(getent passwd "$APP_USER" | cut -d: -f6)"
APP_DIR="/srv/migrainia"
UPLOAD_DIR="${UPLOAD_DIR:-$APP_HOME/migrainia}"   # dossier où les fichiers ont été envoyés
PORT="${PORT:-8080}"

echo "==> Installation de PHP et Composer"
apt-get update -q
apt-get install -y -q php-cli php-sqlite3 php-mbstring php-xml php-curl php-zip php-gd php-intl unzip composer

echo "==> Application dans $APP_DIR (propriétaire : $APP_USER)"
install -d -o "$APP_USER" -g "$APP_USER" -m 755 "$APP_DIR"
if [ -d "$UPLOAD_DIR" ] && [ "$UPLOAD_DIR" != "$APP_DIR" ]; then
    cp -a "$UPLOAD_DIR"/. "$APP_DIR"/
    chown -R "$APP_USER":"$APP_USER" "$APP_DIR"
    rm -rf "$UPLOAD_DIR"
    echo "    déplacée depuis $UPLOAD_DIR"
fi

echo "==> Service systemd migrainia (port $PORT)"
cat > /etc/systemd/system/migrainia.service <<UNIT
[Unit]
Description=Migrainia (Laravel)
After=network-online.target
Wants=network-online.target
StartLimitIntervalSec=0

[Service]
User=$APP_USER
Group=$APP_USER
WorkingDirectory=$APP_DIR
Environment=PHP_CLI_SERVER_WORKERS=4
ExecStart=/usr/bin/php artisan serve --host=0.0.0.0 --port=$PORT --no-reload
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
UNIT

systemctl daemon-reload
systemctl enable --now migrainia

echo
echo "OK. PHP $(php -r 'echo PHP_VERSION;') installé, application dans $APP_DIR, service migrainia activé."
echo "L'app répondra sur http://$(hostname -I | awk '{print $1}'):$PORT une fois la configuration terminée."
