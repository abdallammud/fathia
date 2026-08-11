#!/bin/bash
# -----------------------------------------------------------------------------
# Fathia Events — local development launcher
#
# Starts a private MariaDB instance (port 3307) plus the PHP built-in web
# server (port 8765). Uses XAMPP's MariaDB binaries but its OWN data directory
# in ~/.local/share/fathia-mysql, so it never touches XAMPP's databases and
# never needs sudo.
#
#   ./start.sh          start both services
#   ./start.sh stop     stop both services
# -----------------------------------------------------------------------------
set -u

XAMPP=/Applications/XAMPP/xamppfiles
DATADIR="$HOME/.local/share/fathia-mysql"
MYCNF="$HOME/.local/share/fathia-mysql-my.cnf"
APPDIR="$(cd "$(dirname "$0")" && pwd)"       # the app folder itself
APPROOT="$(dirname "$APPDIR")"                # its parent = dev document root
APPNAME="$(basename "$APPDIR")"               # folder name, e.g. fathia_sys
WEB_PORT=8765
URL="http://localhost:$WEB_PORT/$APPNAME/auth/login.php"

stop_all() {
    echo "Stopping PHP server on port $WEB_PORT..."
    lsof -ti tcp:$WEB_PORT | xargs kill 2>/dev/null
    echo "Stopping MariaDB..."
    "$XAMPP/bin/mariadb-admin" --defaults-file="$MYCNF" -u root shutdown 2>/dev/null
    echo "Stopped."
}

[ "${1:-}" = "stop" ] && { stop_all; exit 0; }

# ---- MariaDB ----------------------------------------------------------------
if "$XAMPP/bin/mariadb" --defaults-file="$MYCNF" -u root -e "SELECT 1" >/dev/null 2>&1; then
    echo "MariaDB already running on port 3307."
else
    echo "Starting MariaDB on port 3307..."
    "$XAMPP/sbin/mysqld" --defaults-file="$MYCNF" >"$DATADIR/server.log" 2>&1 &
    for i in $(seq 1 20); do
        "$XAMPP/bin/mariadb" --defaults-file="$MYCNF" -u root -e "SELECT 1" >/dev/null 2>&1 && break
        sleep 1
    done
    if "$XAMPP/bin/mariadb" --defaults-file="$MYCNF" -u root -e "SELECT 1" >/dev/null 2>&1; then
        echo "MariaDB is up."
    else
        echo "MariaDB failed to start. See $DATADIR/server.log"
        exit 1
    fi
fi

# ---- Web server -------------------------------------------------------------
if lsof -ti tcp:$WEB_PORT >/dev/null 2>&1; then
    echo "Something is already listening on port $WEB_PORT."
else
    echo "Starting PHP server on port $WEB_PORT..."
    # router.php gives the built-in server the clean URLs .htaccess provides
    # under Apache (php -S ignores .htaccess).
    ( cd "$APPROOT" && PHP_CLI_SERVER_WORKERS=4 php -S localhost:$WEB_PORT -t "$APPROOT" \
        "$APPDIR/router.php" >"$DATADIR/php-server.log" 2>&1 & )
    sleep 2
fi

echo
echo "  App:   $URL"
echo "  Login: admin@fathiaevents.com / Admin@123"
echo
echo "  NOTE: includes/config.php now points at XAMPP's MySQL (port 3306) so the"
echo "        database is visible in phpMyAdmin. To use this private instance"
echo "        instead, set DB_PORT to 3307 and import database/schema.sql into it."
echo
echo "  Stop with: ./start.sh stop"
