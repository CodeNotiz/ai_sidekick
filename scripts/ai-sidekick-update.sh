#!/usr/bin/env bash
#
# Spielt die App „Assistent (API von Mammouth.ai)“ in einen Nextcloud-Container ein.
# Funktioniert für Updates und für die erste Installation. Ist noch die frühere App
# mammouth_assistant aktiv, werden ihre Daten kopiert und sie wird danach abgeschaltet.
#
# Aufruf:   bash ai-sidekick-update.sh [Paket] [Container]
# Beispiel: bash ai-sidekick-update.sh /root/ai_sidekick.tar.gz nextcloud-app
#
# Ohne Angaben: ai_sidekick.tar.gz neben diesem Skript, Container nextcloud-app.

set -Eeuo pipefail

APP="ai_sidekick"
OLD_APP="mammouth_assistant" # so hieß die App bis Version 1.6.2
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PACKAGE="${1:-$HERE/$APP.tar.gz}"
CONTAINER="${2:-nextcloud-app}"
BACKUP_DIR="$HERE/ai-sidekick-backups"
KEEP_BACKUPS=5

STAGE="/tmp/$APP-update"
BACKUP=""
SWAPPED=0

info()  { printf '\n==> %s\n' "$*"; }
fail()  { printf '\nFEHLER: %s\n' "$*" >&2; exit 1; }

# Befehl im Container, als root oder als Besitzer der Nextcloud-Dateien
in_container() { docker exec -u 0 "$CONTAINER" "$@"; }
occ()          { docker exec -u "$OWNER" "$CONTAINER" php occ --no-ansi "$@"; }

package_version() { tar xzOf "$PACKAGE" "$APP/appinfo/info.xml" | sed -n 's:.*<version>\(.*\)</version>.*:\1:p' | head -n1; }
folder_version()  { in_container cat "$1/appinfo/info.xml" 2>/dev/null | sed -n 's:.*<version>\(.*\)</version>.*:\1:p' | head -n1; }

cleanup() {
	local code=$?
	trap - EXIT
	if [[ $code -ne 0 && $SWAPPED -eq 1 && -n "$BACKUP" ]]; then
		printf '\nDas Einspielen ist fehlgeschlagen, ich stelle den alten Stand wieder her ...\n' >&2
		if in_container rm -rf "$TARGET" && docker exec -i -u 0 "$CONTAINER" tar xzf - -C "$APPS_DIR" < "$BACKUP"; then
			printf 'Die vorherigen Dateien sind wieder da.\n' >&2
		else
			printf 'Das hat nicht geklappt. Die Sicherung liegt hier: %s\n' "$BACKUP" >&2
		fi
	fi
	in_container rm -rf "$STAGE" >/dev/null 2>&1 || true
	exit "$code"
}

# --- Prüfen, bevor irgendetwas verändert wird ---------------------------------

command -v docker >/dev/null || fail "Docker ist hier nicht installiert."
[[ -f "$PACKAGE" ]] || fail "Paket nicht gefunden: $PACKAGE"
[[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null || true)" == "true" ]] \
	|| fail "Der Container \"$CONTAINER\" läuft nicht oder heißt anders. Alle Namen zeigt: docker ps --format '{{.Names}}'"

CONTENT="$(tar tzf "$PACKAGE" 2>/dev/null)" || fail "Das Paket ist beschädigt oder kein .tar.gz-Archiv."
if grep -qvE "^$APP(/|\$)" <<<"$CONTENT" || grep -qE '(^|/)\.\.(/|$)' <<<"$CONTENT"; then
	fail "Das Paket enthält Dateien außerhalb von $APP/."
fi
for file in appinfo/info.xml vendor/autoload.php "js/$APP-main.mjs"; do
	grep -qxF "$APP/$file" <<<"$CONTENT" \
		|| fail "Im Paket fehlt $file. Das Archiv \"Source code\" von GitHub geht nicht, nimm ai_sidekick.tar.gz."
done
NEW="$(package_version)"
[[ -n "$NEW" ]] || fail "Im Paket steht keine Versionsnummer."

OWNER="$(in_container stat -c '%u:%g' config/config.php 2>/dev/null)" \
	|| fail "Im Container \"$CONTAINER\" wurde keine Nextcloud gefunden."
occ status >/dev/null || fail "occ lässt sich im Container nicht ausführen."

trap cleanup EXIT

# --- Zielordner bestimmen -----------------------------------------------------

TARGET="$(occ app:getpath "$APP" 2>/dev/null | tail -n1 | tr -d '\r' || true)"
if [[ "$TARGET" != */"$APP" ]]; then
	TARGET="$(in_container pwd | tr -d '\r')/custom_apps/$APP"
fi
APPS_DIR="$(dirname "$TARGET")"
in_container test -d "$APPS_DIR" || fail "Der App-Ordner $APPS_DIR fehlt im Container."

OLD=""
if in_container test -d "$TARGET"; then
	OLD="$(folder_version "$TARGET" || true)"
fi

echo "Container:    $CONTAINER"
echo "App-Ordner:   $TARGET"
echo "Installiert:  ${OLD:-noch nicht}"
echo "Neues Paket:  $NEW"

if [[ -n "$OLD" && "$OLD" != "$NEW" && "$(printf '%s\n%s\n' "$OLD" "$NEW" | sort -V | tail -n1)" == "$OLD" ]]; then
	fail "Das Paket ist älter als die installierte Version. Nextcloud unterstützt keinen Rückschritt."
fi

# --- Sichern ------------------------------------------------------------------

if [[ -n "$OLD" ]]; then
	info "Alte Version sichern"
	mkdir -p "$BACKUP_DIR"
	BACKUP="$BACKUP_DIR/$APP-$OLD-$(date +%Y%m%d-%H%M%S).tar.gz"
	in_container tar czf - -C "$APPS_DIR" "$APP" > "$BACKUP"
	tar tzf "$BACKUP" >/dev/null || fail "Die Sicherung ist nicht lesbar, ich breche ab."
	echo "$BACKUP"
fi

# --- Einspielen ---------------------------------------------------------------

info "Paket in den Container kopieren und entpacken"
in_container rm -rf "$STAGE"
in_container mkdir -p "$STAGE"
docker exec -i -u 0 "$CONTAINER" tar xzf - -C "$STAGE" < "$PACKAGE"
in_container chown -R "$OWNER" "$STAGE/$APP"

if [[ -n "$OLD" ]] && in_container diff -rq "$STAGE/$APP" "$TARGET" >/dev/null 2>&1; then
	echo "Hinweis: Das Paket ist Datei für Datei gleich mit dem, was schon installiert ist."
fi

info "Dateien austauschen"
SWAPPED=1
in_container rm -rf "$TARGET"
in_container mv "$STAGE/$APP" "$TARGET"

if [[ -z "$OLD" ]]; then
	info "App aktivieren"
	# Galt die frühere App nur für bestimmte Gruppen, gilt das auch für die neue.
	GROUPS_ARGS=()
	while IFS= read -r group; do
		[[ -z "$group" ]] || GROUPS_ARGS+=("--groups=$group")
	done < <(docker exec -u "$OWNER" "$CONTAINER" php -r '
		$g = json_decode($argv[1], true); if (is_array($g)) { echo implode("\n", $g), "\n"; }
	' -- "$(occ config:app:get "$OLD_APP" enabled 2>/dev/null || true)")
	occ app:enable "$APP" ${GROUPS_ARGS[@]+"${GROUPS_ARGS[@]}"}
elif [[ "$(occ status --output=json)" == *'"needsDbUpgrade":true'* ]]; then
	info "Nextcloud aktualisieren (occ upgrade)"
	# Ab hier kann sich die Datenbank ändern. Alte Dateien zurückzuspielen würde dann schaden.
	SWAPPED=0
	occ upgrade || fail "occ upgrade ist fehlgeschlagen. Die Meldungen oben zeigen den Grund. Die alten Dateien liegen in $BACKUP"
else
	echo "Kein Datenbank-Update nötig."
fi
SWAPPED=0

if [[ "$(occ app:list --enabled --output=json)" == *"\"$OLD_APP\""* ]]; then
	info "Daten der früheren App $OLD_APP übernehmen"
	occ "$APP:import-old-app" \
		|| fail "Die Übernahme hat nicht geklappt. Die frühere App bleibt aktiv, ihre Daten sind unverändert."
	occ app:disable "$OLD_APP"
	echo "Die alten Daten sind noch da. Wie du sie löschst, steht in der README."
fi

# PHP merkt sich geladenen Code. Sanft neu laden, laufende Zugriffe werden dabei nicht abgebrochen.
info "PHP neu laden"
if in_container sh -c 'command -v apache2ctl' >/dev/null 2>&1; then
	in_container apache2ctl graceful >/dev/null 2>&1 && echo "Erledigt." \
		|| echo "Hinweis: Neu laden ging nicht. Falls noch der alte Stand erscheint: docker restart $CONTAINER"
elif in_container sh -c 'command -v php-fpm' >/dev/null 2>&1; then
	in_container kill -USR2 1 >/dev/null 2>&1 && echo "Erledigt." \
		|| echo "Hinweis: Neu laden ging nicht. Falls noch der alte Stand erscheint: docker restart $CONTAINER"
else
	echo "Kein Apache und kein PHP-FPM gefunden. Falls noch der alte Stand erscheint: docker restart $CONTAINER"
fi

# --- Kontrolle ----------------------------------------------------------------

if [[ "$(occ status --output=json)" == *'"maintenance":true'* ]]; then
	fail "Nextcloud ist noch im Wartungsmodus. Ausschalten: docker exec -u $OWNER $CONTAINER php occ maintenance:mode --off"
fi
[[ "$(folder_version "$TARGET")" == "$NEW" ]] || fail "Nach dem Update stimmt die Version nicht."
if [[ "$(occ app:list --enabled --output=json)" != *"\"$APP\""* ]]; then
	echo "Hinweis: Die App ist installiert, aber abgeschaltet. Einschalten: docker exec -u $OWNER $CONTAINER php occ app:enable $APP"
fi

# Nur die neuesten Sicherungen behalten
if [[ -d "$BACKUP_DIR" ]]; then
	find "$BACKUP_DIR" -maxdepth 1 -type f -name "$APP-*.tar.gz" -printf '%T@ %p\n' \
		| sort -rn | tail -n +"$((KEEP_BACKUPS + 1))" | cut -d' ' -f2- \
		| while IFS= read -r file; do rm -f -- "$file"; done
fi

info "Fertig: Version $NEW läuft. Lade Nextcloud im Browser einmal mit Strg+F5 neu."
