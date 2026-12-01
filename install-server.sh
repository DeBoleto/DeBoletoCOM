#!/bin/bash
#
# Instala en un servidor Debian (12 bookworm o 13 trixie) todo lo que necesitan
# los tres proyectos de DeBoleto en producción:
#
#   - DeBoletoCOM   (Laravel 13, PHP 8.3, Vite, Horizon, Reverb)   /var/www/DeBoletoCOM
#   - deboleto      (deboletox, Laravel 10, PHP 8.3)                /var/www/deboleto
#   - deboletoadmin (Django 5.1, Python 3.12, Gunicorn)             /var/www/deboletoadmin
#
# Herramientas: Nginx, PHP 8.3-FPM (repositorio sury), Composer, Node.js, Python 3.12
# (compilado desde el código fuente), MariaDB, PostgreSQL, Redis, Supervisor,
# Certbot, UFW, Fail2ban y actualizaciones de seguridad automáticas.
#
# Se puede correr más de una vez: lo que ya existe se respeta (bases de datos,
# usuarios, .env, contraseñas generadas).
#
# Uso:
#   sudo ./install-server.sh
#
# Todo se configura con variables de entorno, por ejemplo:
#   sudo DEPLOY_USER=admin \
#        COM_DOMAIN="deboleto.com www.deboleto.com" \
#        ADMIN_DOMAIN="admin.deboleto.com" \
#        LEGACY_DOMAIN="deboleto.net www.deboleto.net" \
#        LEGACY_REPO="https://github.com/DeBoleto/deboleto.git" \
#        LETSENCRYPT_EMAIL="sistemas@deboleto.com" \
#        ./install-server.sh
#
# Las contraseñas generadas quedan en /root/deboleto-credenciales.env (solo root).

set -Eeuo pipefail

# ==========================================================
# CONFIGURACION
# ==========================================================
DEPLOY_USER="${DEPLOY_USER:-admin}"
TIMEZONE="${TIMEZONE:-America/Mexico_City}"

PHP_VERSION="${PHP_VERSION:-8.3}"
NODE_MAJOR="${NODE_MAJOR:-22}"
PYTHON_VERSION="${PYTHON_VERSION:-3.12.11}"

COM_DIR="${COM_DIR:-/var/www/DeBoletoCOM}"
COM_REPO="${COM_REPO:-https://github.com/DeBoleto/DeBoletoCOM.git}"
COM_DOMAIN="${COM_DOMAIN:-deboleto.com www.deboleto.com}"

LEGACY_DIR="${LEGACY_DIR:-/var/www/deboleto}"
LEGACY_REPO="${LEGACY_REPO:-}"
LEGACY_DOMAIN="${LEGACY_DOMAIN:-deboleto.net www.deboleto.net}"

ADMIN_DIR="${ADMIN_DIR:-/var/www/deboletoadmin}"
ADMIN_REPO="${ADMIN_REPO:-https://github.com/DeBoleto/deboletoadmin.git}"
ADMIN_DOMAIN="${ADMIN_DOMAIN:-admin.deboleto.com}"
# El despliegue actual de deboletoadmin usa los settings de "development" (MySQL
# compartido). Los de "production" apuntan a PostgreSQL.
ADMIN_SETTINGS="${ADMIN_SETTINGS:-deboletoadmin.settings.development}"
ADMIN_WORKERS="${ADMIN_WORKERS:-3}"

# MariaDB: esquema compartido por los tres proyectos.
DB_NAME="${DB_NAME:-deboleto}"
DB_USER="${DB_USER:-deboleto}"

# PostgreSQL: base para deboletoadmin con los settings de producción.
PG_DB="${PG_DB:-deboletoadmin}"
PG_USER="${PG_USER:-deboletoadmin}"

# Si se define, Certbot emite los certificados HTTPS de los tres dominios.
LETSENCRYPT_EMAIL="${LETSENCRYPT_EMAIL:-}"

CRED_FILE="/root/deboleto-credenciales.env"
PHP_FPM_SERVICE="php${PHP_VERSION}-fpm"
PHP_FPM_SOCKET="/run/php/php${PHP_VERSION}-fpm.sock"
PYTHON_BIN="/usr/local/bin/python3.12"

export DEBIAN_FRONTEND=noninteractive

# ==========================================================
# UTILIDADES
# ==========================================================
STEP=0
TOTAL_STEPS=18

step() {
    STEP=$((STEP + 1))
    echo ""
    echo "=========================================================="
    echo " [$STEP/$TOTAL_STEPS] $*"
    echo "=========================================================="
}

info() { echo "  -> $*"; }
warn() { echo "  AVISO: $*" >&2; }
fail() { echo "ERROR: $*" >&2; exit 1; }

on_error() {
    echo "" >&2
    echo "ERROR en la línea $1 (código $2). Revisa el mensaje de arriba; el script se puede volver a correr." >&2
}
trap 'on_error $LINENO $?' ERR

APT_OPTS=(-y -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold)

apt_install() {
    apt-get install "${APT_OPTS[@]}" --no-install-recommends "$@"
}

# Primer paquete que exista en este Debian (algunos cambiaron de nombre en trixie).
pkg_available() {
    local pkg
    for pkg in "$@"; do
        if apt-cache show "$pkg" >/dev/null 2>&1; then
            echo "$pkg"
            return 0
        fi
    done
    echo "$1"
}

random_secret() {
    openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c "${1:-32}"
}

# Pone KEY=VALUE en un archivo .env (reemplaza la línea o la agrega).
set_env() {
    local file="$1" key="$2" value="$3"
    if grep -qE "^#?\s*${key}=" "$file"; then
        sed -i -E "s|^#?\s*${key}=.*|${key}=${value}|" "$file"
    else
        printf '%s=%s\n' "$key" "$value" >>"$file"
    fi
}

# Escribe una plantilla (stdin) reemplazando los marcadores __NOMBRE__.
render() {
    local dest="$1"
    sed -e "s|__COM_DIR__|$COM_DIR|g" \
        -e "s|__COM_DOMAIN__|$COM_DOMAIN|g" \
        -e "s|__LEGACY_DIR__|$LEGACY_DIR|g" \
        -e "s|__LEGACY_DOMAIN__|$LEGACY_DOMAIN|g" \
        -e "s|__ADMIN_DIR__|$ADMIN_DIR|g" \
        -e "s|__ADMIN_DOMAIN__|$ADMIN_DOMAIN|g" \
        -e "s|__ADMIN_STATIC__|$ADMIN_STATIC|g" \
        -e "s|__ADMIN_SETTINGS__|$ADMIN_SETTINGS|g" \
        -e "s|__ADMIN_WORKERS__|$ADMIN_WORKERS|g" \
        -e "s|__DEPLOY_USER__|$DEPLOY_USER|g" \
        -e "s|__PHP_FPM_SOCKET__|$PHP_FPM_SOCKET|g" \
        -e "s|__PHP_VERSION__|$PHP_VERSION|g" \
        >"$dest"
}

as_deploy() {
    sudo -u "$DEPLOY_USER" -H env "PATH=/usr/local/bin:/usr/bin:/bin" bash -c "$1"
}

# ==========================================================
step "Validando el servidor"
# ==========================================================
[[ $EUID -eq 0 ]] || fail "Ejecuta el script con sudo."
[[ -r /etc/os-release ]] || fail "No se encontró /etc/os-release."
# shellcheck disable=SC1091
. /etc/os-release
[[ "${ID:-}" == "debian" ]] || fail "Este script es para Debian (se detectó ${ID:-desconocido})."
CODENAME="${VERSION_CODENAME:-}"
case "$CODENAME" in
    bookworm | trixie) info "Debian $VERSION_ID ($CODENAME)" ;;
    *) warn "Debian '$CODENAME' no está probado; se intentará de todos modos." ;;
esac

ADMIN_STATIC="$ADMIN_DIR/static"
[[ "$ADMIN_SETTINGS" == *production* ]] && ADMIN_STATIC="$ADMIN_DIR/staticfiles"

# Contraseñas: se reutilizan las de una corrida anterior.
if [[ -f "$CRED_FILE" ]]; then
    # shellcheck disable=SC1090
    . "$CRED_FILE"
fi
DB_PASSWORD="${DB_PASSWORD:-$(random_secret 32)}"
PG_PASSWORD="${PG_PASSWORD:-$(random_secret 32)}"
REDIS_PASSWORD="${REDIS_PASSWORD:-$(random_secret 40)}"
REVERB_APP_ID="${REVERB_APP_ID:-$((RANDOM * RANDOM % 900000 + 100000))}"
REVERB_APP_KEY="${REVERB_APP_KEY:-$(random_secret 20 | tr '[:upper:]' '[:lower:]')}"
REVERB_APP_SECRET="${REVERB_APP_SECRET:-$(random_secret 20 | tr '[:upper:]' '[:lower:]')}"
DJANGO_SECRET_KEY="${DJANGO_SECRET_KEY:-$(random_secret 64)}"
HORIZON_PASSWORD="${HORIZON_PASSWORD:-$(random_secret 20)}"

umask 077
cat >"$CRED_FILE" <<EOF
# Generado por install-server.sh — no compartir.
DB_NAME=$DB_NAME
DB_USER=$DB_USER
DB_PASSWORD=$DB_PASSWORD
PG_DB=$PG_DB
PG_USER=$PG_USER
PG_PASSWORD=$PG_PASSWORD
REDIS_PASSWORD=$REDIS_PASSWORD
REVERB_APP_ID=$REVERB_APP_ID
REVERB_APP_KEY=$REVERB_APP_KEY
REVERB_APP_SECRET=$REVERB_APP_SECRET
DJANGO_SECRET_KEY=$DJANGO_SECRET_KEY
HORIZON_USER=admin
HORIZON_PASSWORD=$HORIZON_PASSWORD
EOF
chmod 600 "$CRED_FILE"
umask 022
info "Credenciales en $CRED_FILE"

# ==========================================================
step "Paquetes base, zona horaria y locale"
# ==========================================================
apt-get update
apt-get "${APT_OPTS[@]}" upgrade
apt_install ca-certificates curl wget gnupg lsb-release debian-archive-keyring \
    git unzip zip tar xz-utils rsync acl sudo cron logrotate htop \
    build-essential pkg-config make gcc g++ \
    locales tzdata openssl apache2-utils fonts-dejavu-core

timedatectl set-timezone "$TIMEZONE" 2>/dev/null || ln -sf "/usr/share/zoneinfo/$TIMEZONE" /etc/localtime
sed -i -E 's/^#\s*(es_MX.UTF-8 UTF-8)/\1/; s/^#\s*(en_US.UTF-8 UTF-8)/\1/' /etc/locale.gen
locale-gen >/dev/null
update-locale LANG=en_US.UTF-8
info "Zona horaria: $TIMEZONE"

# ==========================================================
step "Usuario de despliegue ($DEPLOY_USER)"
# ==========================================================
if ! id "$DEPLOY_USER" >/dev/null 2>&1; then
    adduser --disabled-password --gecos "" "$DEPLOY_USER"
    info "Usuario $DEPLOY_USER creado (sin contraseña; entra con llave SSH)."
fi
usermod -aG www-data "$DEPLOY_USER"
usermod -aG "$DEPLOY_USER" www-data
mkdir -p /var/www

# ==========================================================
step "PHP $PHP_VERSION (repositorio packages.sury.org)"
# ==========================================================
if [[ ! -f /etc/apt/sources.list.d/php.list ]]; then
    curl -fsSLo /usr/share/keyrings/deb.sury.org-php.gpg https://packages.sury.org/debsuryorg-archive-keyring.gpg
    echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ $CODENAME main" \
        >/etc/apt/sources.list.d/php.list
    apt-get update
fi

apt_install "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-common" \
    "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-pgsql" "php${PHP_VERSION}-sqlite3" \
    "php${PHP_VERSION}-redis" "php${PHP_VERSION}-xml" "php${PHP_VERSION}-mbstring" \
    "php${PHP_VERSION}-curl" "php${PHP_VERSION}-gd" "php${PHP_VERSION}-bcmath" \
    "php${PHP_VERSION}-zip" "php${PHP_VERSION}-intl" "php${PHP_VERSION}-opcache" \
    "php${PHP_VERSION}-readline" "php${PHP_VERSION}-soap" "php${PHP_VERSION}-imagick"

cat >"/etc/php/${PHP_VERSION}/mods-available/deboleto.ini" <<'EOF'
; Ajustes de producción para DeBoleto
expose_php = Off
memory_limit = 512M
upload_max_filesize = 50M
post_max_size = 55M
max_execution_time = 120
max_input_vars = 5000
date.timezone = America/Mexico_City

opcache.enable = 1
opcache.memory_consumption = 256
opcache.interned_strings_buffer = 32
opcache.max_accelerated_files = 30000
opcache.validate_timestamps = 1
opcache.revalidate_freq = 60
realpath_cache_size = 4096K
realpath_cache_ttl = 600
EOF
phpenmod -v "$PHP_VERSION" deboleto

POOL="/etc/php/${PHP_VERSION}/fpm/pool.d/www.conf"
sed -i -E \
    -e 's/^;?\s*pm = .*/pm = dynamic/' \
    -e 's/^;?\s*pm.max_children = .*/pm.max_children = 40/' \
    -e 's/^;?\s*pm.start_servers = .*/pm.start_servers = 8/' \
    -e 's/^;?\s*pm.min_spare_servers = .*/pm.min_spare_servers = 4/' \
    -e 's/^;?\s*pm.max_spare_servers = .*/pm.max_spare_servers = 12/' \
    -e 's/^;?\s*pm.max_requests = .*/pm.max_requests = 1000/' \
    "$POOL"
systemctl enable "$PHP_FPM_SERVICE"
systemctl restart "$PHP_FPM_SERVICE"
info "$(php -v | head -1)"

# ==========================================================
step "Composer"
# ==========================================================
if ! command -v composer >/dev/null 2>&1; then
    EXPECTED_SIGNATURE="$(curl -fsSL https://composer.github.io/installer.sig)"
    php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
    ACTUAL_SIGNATURE="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
    [[ "$EXPECTED_SIGNATURE" == "$ACTUAL_SIGNATURE" ]] || { rm -f /tmp/composer-setup.php; fail "Firma inválida del instalador de Composer."; }
    php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
else
    composer self-update --2 --no-interaction || true
fi
info "$(composer --version --no-interaction 2>/dev/null | head -1)"

# ==========================================================
step "Node.js $NODE_MAJOR (NodeSource)"
# ==========================================================
if ! command -v node >/dev/null 2>&1 || [[ "$(node -v | sed -E 's/^v([0-9]+).*/\1/')" -lt "$NODE_MAJOR" ]]; then
    curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key |
        gpg --dearmor --yes -o /usr/share/keyrings/nodesource.gpg
    echo "deb [signed-by=/usr/share/keyrings/nodesource.gpg] https://deb.nodesource.com/node_${NODE_MAJOR}.x nodistro main" \
        >/etc/apt/sources.list.d/nodesource.list
    apt-get update
    apt_install nodejs
fi
info "Node $(node -v), npm $(npm -v)"

# ==========================================================
step "Python $PYTHON_VERSION (compilado en /usr/local)"
# ==========================================================
apt_install libssl-dev zlib1g-dev libbz2-dev libreadline-dev libsqlite3-dev \
    libncurses-dev libgdbm-dev libnss3-dev libffi-dev liblzma-dev uuid-dev tk-dev \
    libmariadb-dev libmariadb-dev-compat libpq-dev \
    libxml2-dev libxslt1-dev libjpeg-dev libfreetype6-dev \
    libgl1 "$(pkg_available libglib2.0-0t64 libglib2.0-0)" tesseract-ocr tesseract-ocr-spa

if [[ "$("$PYTHON_BIN" -V 2>/dev/null || true)" != "Python $PYTHON_VERSION" ]]; then
    SRC="/usr/local/src/Python-$PYTHON_VERSION"
    mkdir -p /usr/local/src
    curl -fsSL "https://www.python.org/ftp/python/$PYTHON_VERSION/Python-$PYTHON_VERSION.tgz" \
        -o "/usr/local/src/Python-$PYTHON_VERSION.tgz"
    tar -xzf "/usr/local/src/Python-$PYTHON_VERSION.tgz" -C /usr/local/src
    (
        cd "$SRC"
        ./configure --enable-optimizations --with-lto --with-ensurepip=install >/dev/null
        info "Compilando Python (tarda varios minutos)..."
        make -j"$(nproc)" >/dev/null
        make altinstall >/dev/null
    )
    rm -rf "$SRC" "/usr/local/src/Python-$PYTHON_VERSION.tgz"
fi
"$PYTHON_BIN" -m pip install --upgrade --quiet pip setuptools wheel
info "$("$PYTHON_BIN" -V) en $PYTHON_BIN (el python3 del sistema no se toca)"

# ==========================================================
step "MariaDB"
# ==========================================================
apt_install mariadb-server mariadb-client
MEM_MB="$(awk '/MemTotal/ {print int($2 / 1024)}' /proc/meminfo)"
BUFFER_POOL_MB=$((MEM_MB / 4))
((BUFFER_POOL_MB < 256)) && BUFFER_POOL_MB=256
cat >/etc/mysql/mariadb.conf.d/90-deboleto.cnf <<EOF
[mysqld]
bind-address            = 127.0.0.1
character-set-server    = utf8mb4
collation-server        = utf8mb4_unicode_ci
max_connections         = 300
innodb_buffer_pool_size = ${BUFFER_POOL_MB}M
innodb_log_file_size    = 256M
innodb_flush_log_at_trx_commit = 1
max_allowed_packet      = 128M
slow_query_log          = 1
slow_query_log_file     = /var/log/mysql/slow.log
long_query_time         = 2

[client]
default-character-set   = utf8mb4
EOF
systemctl enable mariadb
systemctl restart mariadb

# Equivalente a mysql_secure_installation (root entra solo por socket local).
mariadb <<SQL
DELETE FROM mysql.global_priv WHERE User='';
DELETE FROM mysql.global_priv WHERE User='root' AND Host NOT IN ('localhost', '127.0.0.1', '::1');
DROP DATABASE IF EXISTS test;
DELETE FROM mysql.db WHERE Db='test' OR Db='test\\_%';
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
CREATE USER IF NOT EXISTS '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
ALTER USER '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
info "$(mariadb --version)"
info "Base $DB_NAME y usuario $DB_USER listos (importa el respaldo del esquema heredado)."

# ==========================================================
step "PostgreSQL"
# ==========================================================
apt_install postgresql postgresql-contrib
systemctl enable postgresql
systemctl start postgresql

as_postgres() { (cd /tmp && sudo -u postgres "$@"); }
if ! as_postgres psql -tAc "SELECT 1 FROM pg_roles WHERE rolname='$PG_USER'" | grep -q 1; then
    as_postgres psql -c "CREATE ROLE \"$PG_USER\" LOGIN PASSWORD '$PG_PASSWORD';"
else
    as_postgres psql -c "ALTER ROLE \"$PG_USER\" WITH LOGIN PASSWORD '$PG_PASSWORD';" >/dev/null
fi
if ! as_postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='$PG_DB'" | grep -q 1; then
    as_postgres createdb -O "$PG_USER" -E UTF8 -T template0 "$PG_DB"
fi
as_postgres psql -c "ALTER DATABASE \"$PG_DB\" SET timezone TO '$TIMEZONE';" >/dev/null
info "$(as_postgres psql -tAc 'SHOW server_version;' | head -1) — base $PG_DB, usuario $PG_USER (solo localhost)"

# ==========================================================
step "Redis"
# ==========================================================
apt_install redis-server
REDIS_CONF=/etc/redis/redis.conf
sed -i -E \
    -e 's/^#?\s*bind .*/bind 127.0.0.1 -::1/' \
    -e 's/^#?\s*protected-mode .*/protected-mode yes/' \
    -e 's/^#?\s*supervised .*/supervised systemd/' \
    -e 's/^#?\s*maxmemory-policy .*/maxmemory-policy noeviction/' \
    -e "s/^#?\s*requirepass .*/requirepass $REDIS_PASSWORD/" \
    "$REDIS_CONF"
grep -q "^requirepass " "$REDIS_CONF" || echo "requirepass $REDIS_PASSWORD" >>"$REDIS_CONF"
grep -q "^maxmemory-policy " "$REDIS_CONF" || echo "maxmemory-policy noeviction" >>"$REDIS_CONF"
echo 'vm.overcommit_memory = 1' >/etc/sysctl.d/90-redis.conf
sysctl -q -p /etc/sysctl.d/90-redis.conf
systemctl enable redis-server
systemctl restart redis-server
REDISCLI_AUTH="$REDIS_PASSWORD" redis-cli ping | grep -q PONG || fail "Redis no responde."
info "$(redis-server --version | cut -d' ' -f1-3) con contraseña, solo localhost"

# ==========================================================
step "Nginx, Supervisor y Certbot"
# ==========================================================
apt_install nginx supervisor certbot python3-certbot-nginx

# Debian ya trae "gzip on;" en nginx.conf; aquí solo se complementa.
cat >/etc/nginx/conf.d/00-deboleto.conf <<'EOF'
server_tokens off;
client_max_body_size 50M;

gzip_vary on;
gzip_proxied any;
gzip_comp_level 5;
gzip_min_length 256;
gzip_types text/plain text/css text/xml application/json application/javascript
           application/xml application/rss+xml image/svg+xml;

map $http_upgrade $connection_upgrade {
    default upgrade;
    ''      close;
}
EOF
rm -f /etc/nginx/sites-enabled/default
systemctl enable nginx supervisor

# ==========================================================
step "Descargando los proyectos"
# ==========================================================
clone_project() {
    local repo="$1" dir="$2"
    if [[ -e "$dir" ]]; then
        info "$dir ya existe; no se vuelve a clonar."
        return 0
    fi
    if [[ -z "$repo" ]]; then
        warn "No se indicó repositorio para $dir; súbelo manualmente y vuelve a correr el script."
        return 0
    fi
    install -d -o "$DEPLOY_USER" -g www-data -m 2775 "$dir"
    if ! as_deploy "git clone '$repo' '$dir'"; then
        rmdir "$dir" 2>/dev/null || true
        warn "No se pudo clonar $repo (¿repositorio privado? agrega la llave SSH o token de $DEPLOY_USER)."
    fi
}
clone_project "$COM_REPO" "$COM_DIR"
clone_project "$LEGACY_REPO" "$LEGACY_DIR"
clone_project "$ADMIN_REPO" "$ADMIN_DIR"

# ==========================================================
step "Instalando DeBoletoCOM y deboleto (Laravel)"
# ==========================================================
laravel_env() {
    local dir="$1" url="$2" env="$1/.env"
    if [[ -f "$env" ]]; then
        info "$env ya existe; no se modifica."
        return 1
    fi
    [[ -f "$dir/.env.example" ]] || { warn "$dir no tiene .env.example; crea $env a mano."; return 2; }
    cp "$dir/.env.example" "$env"
    set_env "$env" APP_ENV production
    set_env "$env" APP_DEBUG false
    set_env "$env" APP_URL "$url"
    set_env "$env" LOG_LEVEL warning
    set_env "$env" DB_CONNECTION mysql
    set_env "$env" DB_HOST 127.0.0.1
    set_env "$env" DB_PORT 3306
    set_env "$env" DB_DATABASE "$DB_NAME"
    set_env "$env" DB_USERNAME "$DB_USER"
    set_env "$env" DB_PASSWORD "$DB_PASSWORD"
    set_env "$env" REDIS_HOST 127.0.0.1
    set_env "$env" REDIS_PORT 6379
    set_env "$env" REDIS_PASSWORD "$REDIS_PASSWORD"
    chown "$DEPLOY_USER":www-data "$env"
    chmod 640 "$env"
    return 0
}

laravel_permissions() {
    local dir="$1"
    chown -R "$DEPLOY_USER":www-data "$dir/storage" "$dir/bootstrap/cache"
    chmod -R 2775 "$dir/storage" "$dir/bootstrap/cache"
    setfacl -R -m u:www-data:rwX -m u:"$DEPLOY_USER":rwX "$dir/storage" "$dir/bootstrap/cache"
    setfacl -R -d -m u:www-data:rwX -m u:"$DEPLOY_USER":rwX "$dir/storage" "$dir/bootstrap/cache"
}

laravel_build() {
    local dir="$1" fresh_env="$2"
    as_deploy "cd '$dir' && composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev"
    [[ "$fresh_env" == 0 ]] && as_deploy "cd '$dir' && php artisan key:generate --force"
    if [[ -f "$dir/package.json" ]]; then
        if [[ -f "$dir/package-lock.json" ]]; then
            as_deploy "cd '$dir' && npm ci --no-audit --no-fund"
        else
            as_deploy "cd '$dir' && npm install --no-audit --no-fund"
        fi
        as_deploy "cd '$dir' && npm run build"
    fi
    laravel_permissions "$dir"
    as_deploy "cd '$dir' && php artisan storage:link" || true
    as_deploy "cd '$dir' && php artisan optimize:clear && php artisan config:cache && php artisan view:cache"
    as_deploy "cd '$dir' && php artisan route:cache" || warn "route:cache falló en $dir (nombres de ruta repetidos); se omite."
}

primary_domain() { echo "${1%% *}"; }

if [[ -f "$COM_DIR/artisan" ]]; then
    info "DeBoletoCOM"
    COM_ENV_STATUS=0
    laravel_env "$COM_DIR" "https://$(primary_domain "$COM_DOMAIN")" || COM_ENV_STATUS=$?
    if [[ "$COM_ENV_STATUS" == 0 ]]; then
        ENV="$COM_DIR/.env"
        set_env "$ENV" CACHE_STORE redis
        set_env "$ENV" SESSION_DRIVER redis
        set_env "$ENV" QUEUE_CONNECTION redis
        set_env "$ENV" BROADCAST_CONNECTION reverb
        set_env "$ENV" REVERB_APP_ID "$REVERB_APP_ID"
        set_env "$ENV" REVERB_APP_KEY "$REVERB_APP_KEY"
        set_env "$ENV" REVERB_APP_SECRET "$REVERB_APP_SECRET"
        set_env "$ENV" REVERB_HOST 127.0.0.1
        set_env "$ENV" REVERB_PORT 8080
        set_env "$ENV" REVERB_SCHEME http
        set_env "$ENV" REVERB_SERVER_HOST 127.0.0.1
        set_env "$ENV" REVERB_SERVER_PORT 8080
        set_env "$ENV" REVERB_ALLOWED_ORIGINS "\"${COM_DOMAIN// /,}\""
        # Vacíos: el navegador se conecta al dominio y puerto de la página (Nginx pasa /app a Reverb).
        # shellcheck disable=SC2016  # Laravel interpola ${REVERB_APP_KEY} al leer el .env
        set_env "$ENV" VITE_REVERB_APP_KEY '"${REVERB_APP_KEY}"'
        set_env "$ENV" VITE_REVERB_HOST '""'
        set_env "$ENV" VITE_REVERB_PORT '""'
        set_env "$ENV" VITE_REVERB_SCHEME '""'
    fi
    [[ "$COM_ENV_STATUS" == 2 ]] || laravel_build "$COM_DIR" "$COM_ENV_STATUS"
else
    warn "No hay proyecto Laravel en $COM_DIR; se omite."
fi

if [[ -f "$LEGACY_DIR/artisan" ]]; then
    info "deboleto (deboletox)"
    LEGACY_ENV_STATUS=0
    laravel_env "$LEGACY_DIR" "https://$(primary_domain "$LEGACY_DOMAIN")" || LEGACY_ENV_STATUS=$?
    [[ "$LEGACY_ENV_STATUS" == 2 ]] || laravel_build "$LEGACY_DIR" "$LEGACY_ENV_STATUS"
else
    warn "No hay proyecto Laravel en $LEGACY_DIR; se omite."
fi

# ==========================================================
step "Instalando deboletoadmin (Django + Gunicorn)"
# ==========================================================
if [[ -f "$ADMIN_DIR/manage.py" ]]; then
    chown "$DEPLOY_USER":www-data "$ADMIN_DIR"
    [[ -x "$ADMIN_DIR/.venv/bin/python" ]] || as_deploy "'$PYTHON_BIN' -m venv '$ADMIN_DIR/.venv'"
    as_deploy "'$ADMIN_DIR/.venv/bin/pip' install --upgrade --quiet pip wheel"
    as_deploy "cd '$ADMIN_DIR' && .venv/bin/pip install --quiet -r requirements.txt gunicorn"

    if [[ ! -f "$ADMIN_DIR/.env" ]]; then
        cat >"$ADMIN_DIR/.env" <<EOF
SECRET_KEY=$DJANGO_SECRET_KEY
DB_DATABASE=$DB_NAME
DB_USERNAME=$DB_USER
DB_PASSWORD=$DB_PASSWORD
DB_HOST=127.0.0.1
DB_PORT=3306
POSTGRES_DB=$PG_DB
POSTGRES_USER=$PG_USER
POSTGRES_PASSWORD=$PG_PASSWORD
POSTGRES_HOST=127.0.0.1
POSTGRES_PORT=5432
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_DB=0
REDIS_PASSWORD=$REDIS_PASSWORD
SITE_URL=https://$(primary_domain "$LEGACY_DOMAIN")
DEBOLETOCOM_URL=https://$(primary_domain "$COM_DOMAIN")
EOF
        chown "$DEPLOY_USER":www-data "$ADMIN_DIR/.env"
        chmod 640 "$ADMIN_DIR/.env"
        info "$ADMIN_DIR/.env creado; completa las claves de servicios externos (Twilio, UltraMsg, FTP...)."
    else
        info "$ADMIN_DIR/.env ya existe; no se modifica."
    fi

    install -d -o "$DEPLOY_USER" -g www-data -m 2775 "$ADMIN_DIR/media" "$ADMIN_STATIC"
    if [[ "$ADMIN_SETTINGS" == *production* ]]; then
        as_deploy "cd '$ADMIN_DIR' && DJANGO_SETTINGS_MODULE='$ADMIN_SETTINGS' .venv/bin/python manage.py collectstatic --noinput"
    fi
    as_deploy "cd '$ADMIN_DIR' && DJANGO_SETTINGS_MODULE='$ADMIN_SETTINGS' .venv/bin/python manage.py check --deploy" ||
        warn "manage.py check --deploy reportó avisos; revísalos."

    render /etc/systemd/system/deboletoadmin.service <<'EOF'
[Unit]
Description=Gunicorn deboletoadmin (Django)
After=network.target mariadb.service postgresql.service redis-server.service

[Service]
Type=simple
User=__DEPLOY_USER__
Group=www-data
WorkingDirectory=__ADMIN_DIR__
Environment=DJANGO_SETTINGS_MODULE=__ADMIN_SETTINGS__
Environment=PYTHONUNBUFFERED=1
RuntimeDirectory=deboletoadmin
RuntimeDirectoryMode=0750
UMask=0007
ExecStart=__ADMIN_DIR__/.venv/bin/gunicorn \
    --workers __ADMIN_WORKERS__ \
    --bind unix:/run/deboletoadmin/gunicorn.sock \
    --timeout 120 \
    --graceful-timeout 30 \
    --max-requests 2000 \
    --max-requests-jitter 200 \
    --access-logfile - \
    --error-logfile - \
    deboletoadmin.wsgi:application
ExecReload=/bin/kill -s HUP $MAINPID
Restart=always
RestartSec=5
NoNewPrivileges=true
PrivateTmp=true

[Install]
WantedBy=multi-user.target
EOF
    systemctl daemon-reload
    systemctl enable deboletoadmin
    systemctl restart deboletoadmin
else
    warn "No hay proyecto Django en $ADMIN_DIR; se omite."
fi

# ==========================================================
step "Sitios de Nginx"
# ==========================================================
render /etc/nginx/sites-available/deboletocom <<'EOF'
server {
    listen 80;
    listen [::]:80;
    server_name __COM_DOMAIN__;

    root __COM_DIR__/public;
    index index.php;
    charset utf-8;

    access_log /var/log/nginx/deboletocom_access.log;
    error_log  /var/log/nginx/deboletocom_error.log;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
        try_files $uri =404;
    }

    location /storage/ {
        expires 7d;
        access_log off;
        try_files $uri =404;
    }

    location = /favicon.ico { access_log off; log_not_found off; }

    # Reverb: WebSocket de disponibilidad de asientos
    location ~ ^/(app|apps)/ {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $connection_upgrade;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_read_timeout 120s;
    }

    location /horizon {
        auth_basic "Acceso restringido";
        auth_basic_user_file /etc/nginx/.horizon_passwd;
        try_files $uri /index.php?$query_string;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:__PHP_FPM_SOCKET__;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_buffer_size 128k;
        fastcgi_buffers 4 256k;
        fastcgi_busy_buffers_size 256k;
        fastcgi_read_timeout 120s;
    }

    location ~ /\.(?!well-known) { deny all; }
}
EOF

render /etc/nginx/sites-available/deboleto <<'EOF'
server {
    listen 80;
    listen [::]:80;
    server_name __LEGACY_DOMAIN__;

    root __LEGACY_DIR__/public;
    index index.php;
    charset utf-8;

    access_log /var/log/nginx/deboleto_access.log;
    error_log  /var/log/nginx/deboleto_error.log;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    location ~* \.(?:css|js|jpg|jpeg|png|gif|webp|svg|ico|woff2?)$ {
        expires 7d;
        access_log off;
        try_files $uri =404;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:__PHP_FPM_SOCKET__;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_buffer_size 128k;
        fastcgi_buffers 4 256k;
        fastcgi_busy_buffers_size 256k;
        fastcgi_read_timeout 120s;
    }

    location ~ /\.(?!well-known) { deny all; }
}
EOF

render /etc/nginx/sites-available/deboletoadmin <<'EOF'
upstream deboletoadmin_backend {
    server unix:/run/deboletoadmin/gunicorn.sock fail_timeout=0;
}

server {
    listen 80;
    listen [::]:80;
    server_name __ADMIN_DOMAIN__;

    client_max_body_size 100M;

    access_log /var/log/nginx/deboletoadmin_access.log;
    error_log  /var/log/nginx/deboletoadmin_error.log;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    location /static/ {
        alias __ADMIN_STATIC__/;
        expires 30d;
        access_log off;
    }

    location /media/ {
        alias __ADMIN_DIR__/media/;
        expires 7d;
        access_log off;
    }

    location / {
        proxy_pass http://deboletoadmin_backend;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_connect_timeout 60s;
        proxy_send_timeout 120s;
        proxy_read_timeout 120s;
    }
}
EOF

for SITE in deboletocom deboleto deboletoadmin; do
    ln -sfn "/etc/nginx/sites-available/$SITE" "/etc/nginx/sites-enabled/$SITE"
done

HORIZON_PASSWORD_FILE=/etc/nginx/.horizon_passwd
htpasswd -bc "$HORIZON_PASSWORD_FILE" admin "$HORIZON_PASSWORD" >/dev/null 2>&1
chown root:www-data "$HORIZON_PASSWORD_FILE"
chmod 640 "$HORIZON_PASSWORD_FILE"

chmod o+x /var /var/www
nginx -t
systemctl restart nginx

# ==========================================================
step "Horizon, Reverb y tareas programadas"
# ==========================================================
if [[ -f "$COM_DIR/artisan" ]]; then
    render /etc/supervisor/conf.d/deboletocom.conf <<'EOF'
[program:deboletocom-horizon]
process_name=%(program_name)s
command=/usr/bin/php __COM_DIR__/artisan horizon
directory=__COM_DIR__
user=__DEPLOY_USER__
autostart=true
autorestart=true
redirect_stderr=true
stdout_logfile=__COM_DIR__/storage/logs/horizon.log
stdout_logfile_maxbytes=20MB
stdout_logfile_backups=5
stopwaitsecs=3600

[program:deboletocom-reverb]
process_name=%(program_name)s
command=/usr/bin/php __COM_DIR__/artisan reverb:start --host=127.0.0.1 --port=8080
directory=__COM_DIR__
user=__DEPLOY_USER__
autostart=true
autorestart=true
redirect_stderr=true
stdout_logfile=__COM_DIR__/storage/logs/reverb.log
stdout_logfile_maxbytes=20MB
stdout_logfile_backups=5
minfds=10000
EOF
fi

{
    echo "# Scheduler de Laravel (generado por install-server.sh)"
    echo "SHELL=/bin/bash"
    [[ -f "$COM_DIR/artisan" ]] && echo "* * * * * $DEPLOY_USER cd $COM_DIR && php artisan schedule:run >> /dev/null 2>&1"
    [[ -f "$LEGACY_DIR/artisan" ]] && echo "* * * * * $DEPLOY_USER cd $LEGACY_DIR && php artisan schedule:run >> /dev/null 2>&1"
    true
} >/etc/cron.d/deboleto
chmod 644 /etc/cron.d/deboleto

systemctl restart supervisor
sleep 2
supervisorctl reread >/dev/null
supervisorctl update >/dev/null

render /etc/logrotate.d/deboleto <<'EOF'
__COM_DIR__/storage/logs/*.log __LEGACY_DIR__/storage/logs/*.log {
    daily
    rotate 14
    missingok
    notifempty
    compress
    delaycompress
    copytruncate
    su __DEPLOY_USER__ www-data
}
EOF

# ==========================================================
step "Firewall, Fail2ban y actualizaciones de seguridad"
# ==========================================================
apt_install ufw fail2ban unattended-upgrades apt-listchanges

ufw default deny incoming >/dev/null
ufw default allow outgoing >/dev/null
ufw allow OpenSSH >/dev/null
ufw allow 'Nginx Full' >/dev/null
ufw --force enable >/dev/null
info "UFW: solo SSH, 80 y 443 abiertos (MariaDB, PostgreSQL, Redis y Reverb escuchan en localhost)."

cat >/etc/fail2ban/jail.d/deboleto.local <<'EOF'
[DEFAULT]
bantime  = 1h
findtime = 10m
maxretry = 5
backend  = systemd

[sshd]
enabled = true

[nginx-http-auth]
enabled = true
backend = auto
logpath = /var/log/nginx/*error.log
EOF
systemctl enable fail2ban
systemctl restart fail2ban

cat >/etc/apt/apt.conf.d/20auto-upgrades <<'EOF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
APT::Periodic::AutocleanInterval "7";
EOF
systemctl enable unattended-upgrades >/dev/null 2>&1 || true

# ==========================================================
step "Certificados HTTPS"
# ==========================================================
if [[ -n "$LETSENCRYPT_EMAIL" ]]; then
    for DOMAINS in "$COM_DOMAIN" "$LEGACY_DOMAIN" "$ADMIN_DOMAIN"; do
        ARGS=()
        for D in $DOMAINS; do ARGS+=(-d "$D"); done
        certbot --nginx --non-interactive --agree-tos --redirect -m "$LETSENCRYPT_EMAIL" "${ARGS[@]}" ||
            warn "No se emitió el certificado para '$DOMAINS' (¿el DNS ya apunta a este servidor?)."
    done
    systemctl enable certbot.timer >/dev/null 2>&1 || true
else
    warn "LETSENCRYPT_EMAIL vacío: los sitios quedan en HTTP. Cuando el DNS apunte aquí corre:"
    warn "  certbot --nginx --redirect -m TU_CORREO -d $(primary_domain "$COM_DOMAIN") ..."
fi

# ==========================================================
# RESUMEN
# ==========================================================
service_state() { systemctl is-active "$1" 2>/dev/null || true; }

echo ""
echo "=========================================================="
echo " SERVIDOR LISTO"
echo "=========================================================="
printf '  %-16s %s\n' \
    "Nginx" "$(service_state nginx)" \
    "PHP-FPM" "$(service_state "$PHP_FPM_SERVICE")" \
    "MariaDB" "$(service_state mariadb)" \
    "PostgreSQL" "$(service_state postgresql)" \
    "Redis" "$(service_state redis-server)" \
    "Supervisor" "$(service_state supervisor)" \
    "deboletoadmin" "$(service_state deboletoadmin)"
echo ""
supervisorctl status 2>/dev/null || true
echo ""
echo "  PHP:      $(php -r 'echo PHP_VERSION;')"
echo "  Node:     $(node -v)"
echo "  Python:   $("$PYTHON_BIN" -V 2>&1)"
echo "  Composer: $(composer --version --no-interaction 2>/dev/null | awk '{print $3}')"
echo ""
echo "  Credenciales: $CRED_FILE"
echo ""
echo "  Pendiente a mano:"
echo "   1. Importar el respaldo: mariadb $DB_NAME < respaldo.sql"
echo "   2. Completar en cada .env las llaves externas (OpenPay, Stripe, Twilio,"
echo "      UltraMsg, Stytch, correo, Meta) y luego: php artisan config:cache"
echo "   3. Actualizaciones de DeBoletoCOM: sudo $COM_DIR/update.sh $DEPLOY_USER"
echo "=========================================================="
