# Mammouth-Assistent für Nextcloud 35

Eigenständiger KI-Assistent für [Mammouth AI](https://mammouth.ai). Braucht weder den Nextcloud Assistant noch die OpenAI-Integration.

## Installation (Docker)

`nextcloud` durch den Namen deines Containers ersetzen:

```bash
docker cp mammouth_assistant.tar.gz nextcloud:/tmp/
docker exec nextcloud tar xzf /tmp/mammouth_assistant.tar.gz -C /var/www/html/custom_apps
docker exec nextcloud chown -R www-data:www-data /var/www/html/custom_apps/mammouth_assistant
docker exec -u www-data nextcloud php occ app:enable mammouth_assistant
```

Danach in der Kopfleiste auf das Mammouth-Symbol links neben der Glocke klicken und den eigenen API-Schlüssel eintragen.

## Update

```bash
docker cp mammouth_assistant.tar.gz nextcloud:/tmp/
docker exec nextcloud rm -rf /var/www/html/custom_apps/mammouth_assistant
docker exec nextcloud tar xzf /tmp/mammouth_assistant.tar.gz -C /var/www/html/custom_apps
docker exec nextcloud chown -R www-data:www-data /var/www/html/custom_apps/mammouth_assistant
docker exec -u www-data nextcloud php occ upgrade
```

Nur den Ordner löschen, nicht `occ app:remove` verwenden. Chats und Einstellungen liegen in der Datenbank und bleiben so erhalten.

## Auf bestimmte Nutzer beschränken

```bash
docker exec -u www-data nextcloud php occ app:enable mammouth_assistant --groups=familie
```

## Sprachen

Übersetzungen liegen in `l10n/`, je Sprache eine `.js`- und eine `.json`-Datei mit gleichem Inhalt. Fehlt eine Sprache, erscheint die App auf Englisch.

## Datenschutz

Eingaben, Chatverlauf und angehängte Dateien gehen zur Verarbeitung an `api.mammouth.ai`. Der API-Schlüssel wird verschlüsselt gespeichert. Chats liegen unverschlüsselt in der Nextcloud-Datenbank und werden mit dem Nutzerkonto gelöscht.

## Selbst bauen

```bash
composer install --no-dev
npm install
npm run build
```

`js/` und `vendor/` liegen nicht im Repository und entstehen erst dabei. Danach das Paket für die Installation packen, vom übergeordneten Ordner aus:

```bash
tar czf mammouth_assistant.tar.gz --exclude=node_modules --exclude=.git --exclude=.gitignore mammouth_assistant
```

Lizenz: AGPL-3.0-or-later. Kein offizielles Produkt von Mammouth AI. Name und Logos gehören Mammouth AI.
