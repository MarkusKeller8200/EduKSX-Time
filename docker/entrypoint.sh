#!/bin/sh
# Start des Containers, auch nach jedem Update: Ordner, Schlüssel, Sicherung, Migrationen, Grunddaten.
set -e
cd /var/www/html

melden() { echo "[time] $*"; }

# storage/ ist ein Volume
mkdir -p storage/app/database storage/app/private storage/app/backups storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs

# Geheimnisse aus Dateien (Docker Secrets): NAME_FILE=/pfad setzt NAME
for name in $(env | sed -n 's/^\(APP_KEY\|DB_PASSWORD\|MAIL_PASSWORD\|EDUKSX_METRICS_TOKEN\)_FILE=..*/\1/p'); do
    file="$(printenv "${name}_FILE")"
    [ -r "$file" ] || { melden "${name}_FILE ist nicht lesbar." >&2; exit 1; }
    export "$name=$(tr -d '\r\n' < "$file")"
done

# APP_KEY aus der Umgebung oder einmalig erzeugt im Volume
if [ -z "${APP_KEY:-}" ]; then
    if [ ! -s storage/app/.app_key ]; then
        (umask 077; php -r 'echo "base64:".base64_encode(random_bytes(32));' > storage/app/.app_key)
        melden "Neuer Schlüssel erzeugt."
    fi
    APP_KEY="$(cat storage/app/.app_key)"
    export APP_KEY
fi

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    if [ -s "$DB_DATABASE" ]; then
        # Vollständige Kopie vor dem Umbau; die letzten zehn bleiben
        php -r '
            $pdo = new PDO("sqlite:".getenv("DB_DATABASE"), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("PRAGMA busy_timeout = 10000");
            $pdo->exec("VACUUM INTO ".$pdo->quote("storage/app/backups/vor-start-".gmdate("Ymd\THis\Z").".sqlite"));
        ' || { melden "Sicherung fehlgeschlagen, Start abgebrochen." >&2; exit 1; }
        chmod 600 storage/app/backups/*.sqlite
        ls -1t storage/app/backups/vor-start-*.sqlite | tail -n +11 | xargs -r rm -f
    else
        (umask 077; touch "$DB_DATABASE")
    fi
else
    # Höchstens zwei Minuten auf PostgreSQL warten; dessen Sicherung liegt beim Server (docs/DEPLOY.md)
    i=0
    until php -r '
        try { new PDO(sprintf("pgsql:host=%s;port=%s;dbname=%s", getenv("DB_HOST"), getenv("DB_PORT") ?: "5432", getenv("DB_DATABASE")), getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_TIMEOUT => 3]); } catch (Throwable) { exit(1); }
    '; do
        i=$((i + 1))
        [ "$i" -lt 60 ] || { melden "PostgreSQL nicht erreichbar." >&2; exit 1; }
        sleep 2
    done
fi

php artisan optimize --no-ansi
php artisan migrate --force --no-ansi
if [ "${TIME_DEMO:-false}" = "true" ]; then
    php artisan time:demo --no-ansi
fi
php artisan time:einrichten --no-ansi

chown -R www-data:www-data storage bootstrap/cache public/version.json

# Löschfristen und Aufräumen laufen in diesem Container mit (routes/console.php)
if [ "${TIME_SCHEDULER:-true}" = "true" ]; then
    (
        while true; do
            setpriv --reuid=www-data --regid=www-data --init-groups php artisan schedule:work --no-ansi > /dev/null || true
            melden "Planer beendet, startet neu." >&2
            sleep 10
        done
    ) &
fi

exec "$@"
