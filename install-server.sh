#!/bin/bash
#
# Prepara un servidor Debian (12 bookworm o 13 trixie) con la base que necesitan
# las apps de DeBoleto (Laravel y Django) y cualquier app adicional:
#
#   Nginx, PHP 8.3-FPM (repositorio sury), Composer, Node.js, Python 3.12
#   (compilado desde el código fuente), MariaDB, PostgreSQL, Redis, Supervisor,
#   Certbot, UFW, Fail2ban y actualizaciones de seguridad automáticas.
#
# NO descarga ni configura ninguna app: no crea sitios de Nginx, bases de datos,
# usuarios de BD, .env, servicios ni certificados. Eso se agrega después, app por app.
#
# Se puede correr más de una vez.
#
# Uso:
#   sudo ./install-server.sh
#
# Variables opcionales: DEPLOY_USER, TIMEZONE, PHP_VERSION, NODE_MAJOR, PYTHON_VERSION.
#
# La contraseña generada de Redis queda en /root/deboleto-credenciales.env (solo root).

set -Eeuo pipefail

# ==========================================================
# CONFIGURACION
# ==========================================================
DEPLOY_USER="${DEPLOY_USER:-admin}"
TIMEZONE="${TIMEZONE:-America/Mexico_City}"

PHP_VERSION="${PHP_VERSION:-8.3}"
NODE_MAJOR="${NODE_MAJOR:-22}"
PYTHON_VERSION="${PYTHON_VERSION:-3.12.11}"

CRED_FILE="/root/deboleto-credenciales.env"
PHP_FPM_SERVICE="php${PHP_VERSION}-fpm"
PHP_FPM_SOCKET="/run/php/php${PHP_VERSION}-fpm.sock"
PYTHON_BIN="/usr/local/bin/python3.12"

export DEBIAN_FRONTEND=noninteractive

# ==========================================================
# UTILIDADES
# ==========================================================
STEP=0
TOTAL_STEPS=12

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

# true si el paquete tiene una versión instalable (no solo una referencia virtual).
# Ojo: "apt-cache show" devuelve 0 incluso para paquetes puramente virtuales.
pkg_installable() {
    local cand
    cand="$(LC_ALL=C apt-cache policy "$1" 2>/dev/null | awk '/Candidate:/ {print $2}')"
    [[ -n "$cand" && "$cand" != "(none)" ]]
}

# Primer paquete que exista en este Debian (algunos cambiaron de nombre en trixie).
pkg_available() {
    local pkg
    for pkg in "$@"; do
        if pkg_installable "$pkg"; then
            echo "$pkg"
            return 0
        fi
    done
    echo "$1"
}

random_secret() {
    openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c "${1:-32}"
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

# Contraseñas: se reutilizan las de una corrida anterior.
if [[ -f "$CRED_FILE" ]]; then
    # shellcheck disable=SC1090
    . "$CRED_FILE"
fi
REDIS_PASSWORD="${REDIS_PASSWORD:-$(random_secret 40)}"

# No se sobrescribe el archivo: conserva lo que ya tenga de corridas anteriores.
umask 077
[[ -f "$CRED_FILE" ]] || echo "# Generado por install-server.sh — no compartir." >"$CRED_FILE"
grep -q '^REDIS_PASSWORD=' "$CRED_FILE" || echo "REDIS_PASSWORD=$REDIS_PASSWORD" >>"$CRED_FILE"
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

# Swap: con poca RAM, compilar Python o correr composer/npm termina en OOM
# ("Killed signal"). Se crea /swapfile solo si no hay swap activo.
TOTAL_MEM_MB="$(awk '/MemTotal/ {print int($2 / 1024)}' /proc/meminfo)"
if [[ -z "$(swapon --show --noheadings 2>/dev/null)" ]] && ((TOTAL_MEM_MB < 4096)); then
    SWAP_MB=2048
    ((TOTAL_MEM_MB < 2048)) && SWAP_MB=4096
    FREE_DISK_MB="$(df -Pm / | awk 'NR==2 {print $4}')"
    if ((FREE_DISK_MB < SWAP_MB + 5120)); then
        warn "RAM de ${TOTAL_MEM_MB} MB y sin swap, pero solo hay ${FREE_DISK_MB} MB libres en disco: no se crea /swapfile."
    else
        info "RAM de ${TOTAL_MEM_MB} MB y sin swap: creando /swapfile de ${SWAP_MB} MB"
        rm -f /swapfile
        fallocate -l "${SWAP_MB}M" /swapfile 2>/dev/null \
            || dd if=/dev/zero of=/swapfile bs=1M count="$SWAP_MB" status=none
        chmod 600 /swapfile
        mkswap /swapfile >/dev/null
        swapon /swapfile
        grep -qE '^/swapfile\s' /etc/fstab || echo '/swapfile none swap sw 0 0' >>/etc/fstab
        echo 'vm.swappiness=10' >/etc/sysctl.d/90-deboleto-swap.conf
        sysctl -q -p /etc/sysctl.d/90-deboleto-swap.conf
    fi
fi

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
if ! pkg_installable "php${PHP_VERSION}-common"; then
    info "php${PHP_VERSION} no está en los repos de Debian; agregando packages.sury.org"
    curl -fsSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb \
        || fail "No se pudo descargar la llave de packages.sury.org."
    dpkg -i /tmp/debsuryorg-archive-keyring.deb || fail "No se pudo instalar debsuryorg-archive-keyring."
    rm -f /tmp/debsuryorg-archive-keyring.deb
    echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ $CODENAME main" \
        >/etc/apt/sources.list.d/php.list
    apt-get update
    pkg_installable "php${PHP_VERSION}-common" \
        || fail "php${PHP_VERSION} sigue sin estar disponible para '$CODENAME'. Revisa /etc/apt/sources.list.d/php.list."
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
    rm -rf "$SRC"   # una compilación interrumpida deja objetos a medias
    curl -fsSL "https://www.python.org/ftp/python/$PYTHON_VERSION/Python-$PYTHON_VERSION.tgz" \
        -o "/usr/local/src/Python-$PYTHON_VERSION.tgz"
    tar -xzf "/usr/local/src/Python-$PYTHON_VERSION.tgz" -C /usr/local/src

    # LTO usa ~1 GB de RAM por proceso de gcc: con -j$(nproc) el kernel mata al
    # compilador (OOM) en servidores chicos. Ajustamos jobs y flags según la memoria.
    PY_MEM_MB="$(awk '/MemAvailable/ {print int($2 / 1024)}' /proc/meminfo)"
    PY_JOBS=$((PY_MEM_MB / 1024))
    ((PY_JOBS < 1)) && PY_JOBS=1
    ((PY_JOBS > $(nproc))) && PY_JOBS=$(nproc)
    PY_CONFIGURE=(--enable-optimizations --with-ensurepip=install)
    if ((PY_MEM_MB >= 3072)); then
        PY_CONFIGURE+=(--with-lto)
    else
        warn "Solo ${PY_MEM_MB} MB de RAM libres: se compila Python sin LTO para evitar que el kernel mate a gcc."
    fi
    (
        cd "$SRC"
        ./configure "${PY_CONFIGURE[@]}" >/dev/null
        info "Compilando Python con $PY_JOBS proceso(s) (tarda varios minutos)..."
        make -j"$PY_JOBS" >/dev/null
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
FLUSH PRIVILEGES;
SQL
info "$(mariadb --version)"
info "Sin bases ni usuarios de apps: créalos cuando agregues cada app."

# ==========================================================
step "PostgreSQL"
# ==========================================================
apt_install postgresql postgresql-contrib
systemctl enable postgresql
systemctl start postgresql

as_postgres() { (cd /tmp && sudo -u postgres "$@"); }
info "$(as_postgres psql -tAc 'SHOW server_version;' | head -1) (solo localhost, sin bases ni roles de apps)"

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

# Ajustes globales en conf.d. Solo se agrega cada directiva si nginx.conf no la
# tiene ya activa: Nginx falla con "directive is duplicate" (p. ej. trixie ya trae
# "server_tokens off;" activo).
NGINX_EXTRA=/etc/nginx/conf.d/00-deboleto.conf
rm -f "$NGINX_EXTRA"
nginx_directive() {
    local name="$1" line="$2"
    grep -qE "^\s*${name}\s" /etc/nginx/nginx.conf || echo "$line" >>"$NGINX_EXTRA"
}
nginx_directive server_tokens        "server_tokens off;"
nginx_directive client_max_body_size "client_max_body_size 50M;"
nginx_directive gzip_vary            "gzip_vary on;"
nginx_directive gzip_proxied         "gzip_proxied any;"
nginx_directive gzip_comp_level      "gzip_comp_level 5;"
nginx_directive gzip_min_length      "gzip_min_length 256;"
nginx_directive gzip_types           "gzip_types text/plain text/css text/xml application/json application/javascript application/xml application/rss+xml image/svg+xml;"
if ! grep -qE '^\s*map\s+\$http_upgrade' /etc/nginx/nginx.conf; then
    cat >>"$NGINX_EXTRA" <<'EOF'

map $http_upgrade $connection_upgrade {
    default upgrade;
    ''      close;
}
EOF
fi
systemctl enable nginx supervisor
systemctl enable certbot.timer >/dev/null 2>&1 || true
nginx -t
systemctl restart nginx

# ==========================================================
step "Firewall, Fail2ban y actualizaciones de seguridad"
# ==========================================================
apt_install ufw fail2ban unattended-upgrades apt-listchanges

ufw default deny incoming >/dev/null
ufw default allow outgoing >/dev/null
ufw allow OpenSSH >/dev/null
ufw allow 'Nginx Full' >/dev/null
ufw --force enable >/dev/null
info "UFW: solo SSH, 80 y 443 abiertos (MariaDB, PostgreSQL y Redis escuchan solo en localhost)."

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
    "Supervisor" "$(service_state supervisor)"
echo ""
echo "  PHP:      $(php -r 'echo PHP_VERSION;')"
echo "  Node:     $(node -v)"
echo "  Python:   $("$PYTHON_BIN" -V 2>&1)"
echo "  Composer: $(composer --version --no-interaction 2>/dev/null | awk '{print $3}')"
echo ""
echo "  Credenciales: $CRED_FILE"
echo ""
echo "  Por cada app que agregues:"
echo "   - Clonarla en /var/www/<app> como $DEPLOY_USER"
echo "   - Crear su base y usuario en MariaDB o PostgreSQL"
echo "   - Agregar su sitio en /etc/nginx/sites-available/ y enlazarlo en sites-enabled/"
echo "   - Si usa colas/websockets: su programa en /etc/supervisor/conf.d/"
echo "   - HTTPS: certbot --nginx --redirect -m TU_CORREO -d dominio.com"
echo "   - PHP-FPM socket: $PHP_FPM_SOCKET | Python: $PYTHON_BIN"
echo "=========================================================="

