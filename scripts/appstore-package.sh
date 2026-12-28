#!/usr/bin/env bash
#
# Signiert ein fertiges Paket für den Nextcloud App Store.
#
# Aufruf:   bash appstore-package.sh [Paket] [Container] [Ordner mit Schlüssel und Zertifikat]
# Beispiel: bash appstore-package.sh mammouth_assistant.tar.gz nextcloud-app ~/.nextcloud/certificates
#
# Das signierte Paket liegt danach im Ordner appstore neben diesem Skript. Die Ausgabe
# zeigt die Signaturen für die Webseite. Der private Schlüssel wird nie angezeigt. Für das
# Signieren liegt er kurz in einem geschützten Ordner im Container und wird danach gelöscht.

set -Eeuo pipefail
umask 077

APP="mammouth_assistant"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PACKAGE="${1:-$HERE/$APP.tar.gz}"
CONTAINER="${2:-nextcloud-app}"
CERTS="${3:-$HOME/.nextcloud/certificates}"
KEY="$CERTS/$APP.key"
CRT="$CERTS/$APP.crt"
OUT="$HERE/appstore"
INSIDE=""
WORK=""

info() { printf '\n==> %s\n' "$*"; }
fail() { printf '\nFEHLER: %s\n' "$*" >&2; exit 1; }
in_container() { docker exec -u "$OWNER" "$CONTAINER" "$@"; }

cleanup() {
	local code=$?
	trap - EXIT
	if [[ -n "$INSIDE" ]] && ! in_container rm -rf "$INSIDE"; then
		printf '\nACHTUNG: Bitte lösche den Ordner %s im Container selbst, darin liegt der Schlüssel.\n' "$INSIDE" >&2
		code=1
	fi
	[[ -z "$WORK" ]] || rm -rf "$WORK"
	exit "$code"
}
trap cleanup EXIT

# --- Prüfen --------------------------------------------------------------------

for tool in docker openssl tar; do
	command -v "$tool" >/dev/null || fail "$tool ist hier nicht installiert."
done
[[ -f "$PACKAGE" ]] || fail "Paket nicht gefunden: $PACKAGE"
[[ -f "$KEY" ]] || fail "Privater Schlüssel nicht gefunden: $KEY"
[[ -f "$CRT" ]] || fail "Zertifikat nicht gefunden: $CRT (du bekommst es nach der Freigabe deines Antrags)"
SUBJECT="$(openssl x509 -in "$CRT" -noout -subject -nameopt multiline)" || fail "Das Zertifikat ist nicht lesbar: $CRT"
grep -qE "commonName *= $APP\$" <<<"$SUBJECT" \
	|| fail "Das Zertifikat ist nicht für $APP ausgestellt."
[[ "$(openssl x509 -in "$CRT" -noout -pubkey)" == "$(openssl pkey -in "$KEY" -pubout)" ]] \
	|| fail "Schlüssel und Zertifikat gehören nicht zusammen."
[[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null || true)" == "true" ]] \
	|| fail "Der Container \"$CONTAINER\" läuft nicht oder heißt anders."

CONTENT="$(tar tzf "$PACKAGE" 2>/dev/null)" || fail "Das Paket ist beschädigt oder kein .tar.gz-Archiv."
if grep -qvE "^$APP(/|\$)" <<<"$CONTENT" || grep -qE '(^|/)(\.\.|\.git|node_modules)(/|$)' <<<"$CONTENT"; then
	fail "Das Paket enthält Dateien, die nicht hineingehören."
fi
VERSION="$(tar xzOf "$PACKAGE" "$APP/appinfo/info.xml" | sed -n 's:.*<version>\(.*\)</version>.*:\1:p' | head -n1)"
[[ -n "$VERSION" ]] || fail "Im Paket steht keine Versionsnummer."

OWNER="$(docker exec -u 0 "$CONTAINER" stat -c %u config/config.php)" || fail "Im Container wurde keine Nextcloud gefunden."

# --- Signieren -----------------------------------------------------------------

info "Signiere $APP $VERSION"
WORK="$(mktemp -d)"
INSIDE="$(in_container mktemp -d /tmp/mammouth-sign.XXXXXX)"
docker exec -i -u "$OWNER" "$CONTAINER" tar xzf - -C "$INSIDE" < "$PACKAGE"
docker exec -i -u "$OWNER" "$CONTAINER" sh -c 'umask 077; cat > "$1"' sh "$INSIDE/app.key" < "$KEY"
docker exec -i -u "$OWNER" "$CONTAINER" sh -c 'cat > "$1"' sh "$INSIDE/app.crt" < "$CRT"
in_container rm -f "$INSIDE/$APP/appinfo/signature.json"
in_container php occ --no-ansi integrity:sign-app \
	--privateKey="$INSIDE/app.key" --certificate="$INSIDE/app.crt" --path="$INSIDE/$APP"
in_container rm -f "$INSIDE/app.key"

info "Prüfe die Signatur"
in_container php occ --no-ansi integrity:check-app --path="$INSIDE/$APP" "$APP" \
	|| fail "Nextcloud erkennt die Signatur nicht an. Stammt das Zertifikat von Nextcloud?"

tar xzf "$PACKAGE" -C "$WORK"
in_container cat "$INSIDE/$APP/appinfo/signature.json" > "$WORK/$APP/appinfo/signature.json"
[[ -s "$WORK/$APP/appinfo/signature.json" ]] || fail "Es ist keine Signatur entstanden."
chmod -R u=rwX,go=rX "$WORK/$APP"
mkdir -p "$OUT"
tar czf "$OUT/$APP.tar.gz" --owner=0 --group=0 -C "$WORK" "$APP"
chmod 644 "$OUT/$APP.tar.gz"

sign() { openssl dgst -sha512 -sign "$KEY" "$@" | openssl base64; }

info "Fertig: $OUT/$APP.tar.gz"
printf '\nNur beim ersten Mal, Signatur der App-ID für die Registrierung:\n\n'
printf '%s' "$APP" | sign
printf '\nSignatur des Pakets für das Hochladen von Version %s:\n\n' "$VERSION"
sign "$OUT/$APP.tar.gz"
printf '\nHäng genau dieses Paket an das GitHub-Release. Ein anderes passt nicht zur Signatur.\n'
