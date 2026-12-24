#!/usr/bin/env bash
# EduKSX-Time auf dem eigenen Rechner: Stand holen (Checkout), Zweig zusammenführen (Merge), Image bauen und den
# Container «eduksx-time» im lokalen Docker ersetzen. Jeder weitere Aufruf aktualisiert.
#
#   bash scripts/deploy-lokal.sh                     main, dazu der Zweig aus ZWEIG unten, falls es ihn noch gibt
#   bash scripts/deploy-lokal.sh --nur-main          nur main
#   bash scripts/deploy-lokal.sh --zweig <name>      main und ein anderer Zweig
#   bash scripts/deploy-lokal.sh --push              den Merge zusätzlich nach GitHub (main) übertragen
#   bash scripts/deploy-lokal.sh --leer              ohne erfundene Personen starten (eigene Datenbank)
#   bash scripts/deploy-lokal.sh --demo              zurück zur Demo
#   bash scripts/deploy-lokal.sh --port 8190         anderer Port
#
# Windows: scripts\deploy-lokal.cmd doppelklicken. Braucht nur Git und Docker Desktop.
# Der Checkout liegt in einer eigenen Kopie; ein vorhandener Arbeitsordner bleibt unberührt. Ohne --push ändert sich auf
# GitHub nichts. Die Daten liegen in Docker-Volumes und bleiben bei jedem Aufruf erhalten.
set -euo pipefail

REPO="${TIME_REPO:-https://github.com/MarkusKeller8200/EduKSX-Time.git}"
ZWEIG="claude/project-thread-fht033"
NAME="eduksx-time"
KENNZEICHEN="ch.eduksx.abbild=time"

meldung() { printf '\n==> %s\n' "$*"; }
abbruch() { printf '\nAbbruch: %s\n' "$*" >&2; exit 1; }
# Git Bash würde /var/www/… in Windows-Pfade umschreiben
docker() { MSYS_NO_PATHCONV=1 command docker "$@"; }

port_belegt() { (exec 3<> "/dev/tcp/127.0.0.1/$1") 2> /dev/null; }

# Besitzer/Name in Kleinbuchstaben: dieselbe Kopie, ob über HTTPS, SSH oder mit «insteadOf» in der Git-Konfiguration
repo_name() { printf '%s' "$1" | tr '[:upper:]' '[:lower:]' | sed -E 's#/+$##; s#\.git$##; s#^.*[:/]([^:/]+/[^:/]+)$#\1#'; }

kennzeichen() { docker container inspect -f "{{index .Config.Labels \"$2\"}}" "$1" 2> /dev/null || true; }

quellordner() {
    local basis="${TIME_ORDNER:-}"
    if [ -z "$basis" ]; then
        if [ -n "${LOCALAPPDATA:-}" ] && command -v cygpath > /dev/null; then
            basis="$(cygpath -m "$LOCALAPPDATA")/eduksx-time-docker"
        else
            basis="${XDG_CACHE_HOME:-$HOME/.cache}/eduksx-time-docker"
        fi
    fi
    printf '%s' "$basis"
}

checkout() {
    meldung "Stand von main holen"
    if [ ! -d "$ordner/.git" ]; then
        [ ! -e "$ordner" ] || [ -z "$(ls -A "$ordner")" ] || abbruch "$ordner gibt es schon, ist aber keine Kopie von EduKSX-Time."
        git -c core.autocrlf=false clone --quiet "$REPO" "$ordner"
    fi
    cd "$ordner"
    git config core.autocrlf false
    [ "$(repo_name "$(git config --get remote.origin.url)")" = "$(repo_name "$REPO")" ] || abbruch "$ordner gehört zu einem anderen Repository."
    git merge --abort 2> /dev/null || true
    git fetch --quiet --prune origin
    # Die Kopie gehört nur diesem Skript: immer genau der Stand von GitHub
    git checkout --quiet --force -B deploy-lokal origin/main
    git clean -fdxq
}

zusammenfuehren() {
    [ -n "$zweig" ] || return 0
    if ! git show-ref --verify --quiet "refs/remotes/origin/$zweig"; then
        [ "$zweig" = "$ZWEIG" ] || abbruch "Den Zweig «$zweig» gibt es auf GitHub nicht."
        meldung "Der Zweig «$zweig» ist schon weg, es gilt main"
        return 0
    fi
    if git merge-base --is-ancestor "origin/$zweig" HEAD || git diff --quiet HEAD "origin/$zweig"; then
        meldung "«$zweig» steckt schon in main"
        return 0
    fi
    meldung "«$zweig» mit main zusammenführen"
    # Der Merge braucht einen Absender, auch wenn auf diesem Rechner keiner eingestellt ist
    git config user.name > /dev/null || git config user.name "EduKSX-Time lokal"
    git config user.email > /dev/null || git config user.email "lokal@eduksx-time.example"
    if ! git merge --quiet --no-stat --no-ff -m "Merge «$zweig»" "origin/$zweig"; then
        git merge --abort || true
        abbruch "main und «$zweig» widersprechen sich. Bitte zuerst den Pull Request auf GitHub bereinigen; ist er schon gemergt, das Skript mit --nur-main starten. Der Container läuft unverändert weiter."
    fi
}

uebertragen() {
    [ "$push" = "ja" ] || return 0
    meldung "Merge nach GitHub übertragen (main)"
    git push origin HEAD:main || abbruch "GitHub nimmt den Merge nicht an. Bitte den Pull Request auf GitHub mergen und das Skript nochmals starten."
}

# Vor dem Bauen: Name frei oder von diesem Skript, Port frei oder vom eigenen Container
schutz() {
    alt="$(docker ps -aq --filter "name=^/$NAME\$")"
    if docker container inspect "$NAME-vorher" > /dev/null 2>&1; then
        [ "$(kennzeichen "$NAME-vorher" ch.eduksx.abbild)" = "time" ] || abbruch "Der Container «$NAME-vorher» stammt nicht von diesem Skript. Bitte umbenennen."
        if [ -z "$alt" ]; then
            # Ein früherer Lauf wurde mitten im Austausch abgebrochen
            docker rename "$NAME-vorher" "$NAME"
            alt="$(docker ps -aq --filter "name=^/$NAME\$")"
        else
            docker rm -f "$NAME-vorher" > /dev/null
        fi
    fi
    if [ -n "$alt" ]; then
        [ "$(kennzeichen "$NAME" ch.eduksx.abbild)" = "time" ] \
            || abbruch "Es gibt schon einen anderen Container «$NAME», z. B. vom Prototyp. Bitte umbenennen und nochmals starten: docker stop $NAME && docker rename $NAME $NAME-alt"
        [ -n "$modus" ] || modus="$(kennzeichen "$NAME" ch.eduksx.time.modus)"
        [ -n "$port" ] || port="$(kennzeichen "$NAME" ch.eduksx.time.port)"
    fi
    modus="${modus:-demo}"
    port="${port:-8180}"
    if port_belegt "$port" && [ "$(kennzeichen "$NAME" ch.eduksx.time.port)" != "$port" ]; then
        abbruch "Port $port ist belegt. Bitte einen anderen wählen, z. B. --port $((port + 10))."
    fi
}

starten() {
    local demo="false"
    [ "$modus" != "demo" ] || demo="true"
    # Nur auf diesem Rechner erreichbar; ohne HTTPS, darum ohne «secure» am Cookie
    docker run --detach --name "$NAME" --restart unless-stopped --init \
        --security-opt no-new-privileges:true \
        --publish "127.0.0.1:$port:80" \
        --volume "$NAME-$modus:/var/www/html/storage" \
        --label "$KENNZEICHEN" --label "ch.eduksx.time.modus=$modus" --label "ch.eduksx.time.port=$port" \
        --env APP_ENV=staging --env APP_STUFE=dev --env "APP_URL=http://localhost:$port" \
        --env SESSION_SECURE_COOKIE=false --env "TIME_DEMO=$demo" \
        "$NAME:lokal" > /dev/null
}

gesund() {
    local stand i
    for i in $(seq 1 90); do
        stand="$(docker container inspect -f '{{.State.Status}} {{.RestartCount}} {{.State.Health.Status}}' "$NAME" 2> /dev/null || echo weg)"
        case "$stand" in
            "running "*" healthy") return 0 ;;
            "running 0 "*) sleep 2 ;;
            *) return 1 ;;
        esac
        [ "$i" -lt 90 ] || return 1
    done
}

ersetzen() {
    meldung "Container «$NAME» ersetzen"
    if [ -n "$alt" ]; then
        docker stop --time 15 "$NAME" > /dev/null
        docker rename "$NAME" "$NAME-vorher"
    fi
    if starten && gesund; then
        [ -z "$alt" ] || docker rm "$NAME-vorher" > /dev/null
        docker image prune --force --filter "label=$KENNZEICHEN" > /dev/null
        return 0
    fi
    printf '\nProtokoll des neuen Containers:\n' >&2
    docker logs --tail 40 "$NAME" >&2 || true
    docker rm -f "$NAME" > /dev/null 2>&1 || true
    [ -n "$alt" ] || abbruch "Der Container startet nicht (Protokoll oben)."
    docker rename "$NAME-vorher" "$NAME"
    docker start "$NAME" > /dev/null
    abbruch "Der neue Stand startet nicht (Protokoll oben). Der bisherige Container läuft wieder. Sicherungen der Datenbank: Volume «$NAME-$modus», Ordner app/backups."
}

main() {
    local zweig="$ZWEIG" push="nein" modus="" port="" alt="" ordner commit
    while [ $# -gt 0 ]; do
        case "$1" in
            --zweig) zweig="${2:?--zweig braucht einen Namen}"; shift 2 ;;
            --nur-main) zweig=""; shift ;;
            --push) push="ja"; shift ;;
            --demo) modus="demo"; shift ;;
            --leer) modus="daten"; shift ;;
            --port) port="${2:?--port braucht eine Zahl}"; shift 2 ;;
            -h | --hilfe | --help) echo "Aufruf: deploy-lokal.sh [--zweig <name> | --nur-main] [--push] [--demo | --leer] [--port <zahl>]"; return 0 ;;
            *) abbruch "Unbekannte Angabe: $1 (siehe --hilfe)" ;;
        esac
    done
    [[ -z "$port" || "$port" =~ ^[0-9]{4,5}$ ]] || abbruch "Der Port ist eine Zahl ab 1024."

    command -v git > /dev/null || abbruch "Git fehlt: https://git-scm.com/downloads"
    type -P docker > /dev/null || abbruch "Docker fehlt: https://www.docker.com/products/docker-desktop/"
    docker info > /dev/null 2>&1 || abbruch "Docker läuft nicht. Bitte Docker Desktop starten."

    ordner="$(quellordner)"
    schutz
    checkout
    zusammenfuehren
    [ -f Dockerfile ] || abbruch "In diesem Stand gibt es noch kein Dockerfile. Ist der Pull Request schon da? Sonst --zweig angeben."

    # Zuerst bauen: Schlägt der Bau fehl, läuft der bisherige Container weiter und auf GitHub ändert sich nichts
    # Der Quellcode-Link in der Fusszeile braucht einen Commit, den es auf GitHub gibt: Bringt main nichts Neues, ist das der
    # Zweig, nicht der Merge auf diesem Rechner
    commit="$(git rev-parse HEAD)"
    if [ -n "$zweig" ] && [ "$push" = "nein" ] && git diff --quiet HEAD "origin/$zweig" 2> /dev/null; then
        commit="$(git rev-parse "origin/$zweig")"
    fi
    meldung "Image bauen, Commit ${commit:0:7} (beim ersten Mal einige Minuten)"
    # shellcheck disable=SC2086  # TIME_BUILD_OPTIONEN darf mehrere Angaben enthalten, z. B. für einen Proxy
    docker build ${TIME_BUILD_OPTIONEN:-} --label "$KENNZEICHEN" --build-arg "TIME_BUILD=$commit" --tag "$NAME:lokal" .
    ersetzen
    uebertragen

    meldung "Fertig: http://localhost:$port"
    if [ "$modus" = "demo" ]; then
        echo "Demo mit erfundenen Personen. Anmelden als lea.muster@schule.example (Mitarbeitende) oder sara.leitung@schule.example (Leitung)."
        echo "Passwort aller Demo-Konten: Muster-Stempeluhr-2027. Leitung und Administration brauchen zusätzlich einen Code, ihn zeigt:"
        echo "$(pwd -W 2> /dev/null || pwd)/scripts/einmalpasswort-demo.html"
    else
        echo "Erstes Konto anlegen: docker exec -it $NAME php artisan time:admin-anlegen <E-Mail> \"<Name>\""
    fi
}

# Als Ganzes gelesen, damit ein Update des Skripts den laufenden Aufruf nicht verändert
main "$@"
exit
