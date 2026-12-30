<p align="center">
  <img src="img/logo.svg" alt="" width="96" height="96">
</p>

<h1 align="center">Assistent (API von Mammouth.ai) für Nextcloud</h1>

<p align="center">
  Chat, Dateiauswertung, Textwerkzeuge und Bilderzeugung mit <a href="https://mammouth.ai/">Mammouth AI</a>, direkt in Nextcloud.
</p>

<p align="center">
  <a href="README.md">English</a> · <b>Deutsch</b> · <a href="README.fr.md">Français</a>
</p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/chat-dark.png">
    <img src="docs/screenshots/chat-light.png" alt="Chat mit angehängter Datei, Beispielinhalt" width="800">
  </picture>
</p>

Die App ist eigenständig. Sie braucht weder den Nextcloud Assistant noch die OpenAI-Integration.

> **Inoffizielles Projekt.** Die App stammt nicht von Mammouth AI und wird nicht von Mammouth AI unterstützt. Der Name Mammouth gehört Mammouth AI.

## Funktionen

- **Chat** mit allen Chat-Modellen, die Mammouth anbietet. Verläufe werden gespeichert, Antworten erscheinen schon beim Schreiben und lassen sich stoppen oder neu erzeugen.
- **Dateien:** im Chat anhängen oder in der Dateien-App *Mammouth fragen* wählen.
- **Vorlagen:** häufig genutzte Anweisungen speichern und in eine Nachricht einfügen. Administratoren können Vorlagen für alle bereitstellen.
- **Suche:** Chats nach Titel und Nachrichtentext finden, in der App oder über die Nextcloud-Suche. Der Inhalt angehängter Dateien wird nicht durchsucht.
- **Zugriff auf Nextcloud:** Wenn du es erlaubst, schlägt der Assistent beim Antworten selbst in Terminen, Kontakten und Dateien nach. Du wählst, welche Daten er durchsuchen darf, und die Antwort zeigt, was er nachgesehen hat.
- **Änderungen nach Bestätigung:** Lass den Assistenten einen Termin anlegen oder verschieben, einen Kontakt anlegen oder eine Datei speichern. Er zeigt genau, was er schreiben will, und ohne deine Bestätigung passiert nichts. Löschen und überschreiben kann er nicht, auch keine Serientermine oder Termine mit Teilnehmern ändern.
- **Als Dokument speichern:** Jede Antwort lässt sich mit einem Klick als Textdatei oder Word-Dokument (.docx) in Nextcloud ablegen. Tabellen in einer Antwort gehen auch als Excel-Datei (.xlsx), mit echten Zahlen, Datumswerten und einfachen Formeln.
- **Kalender:** Termine in einer Antwort finden, prüfen und in einen Nextcloud-Kalender übernehmen. Ohne Bestätigung wird nichts eingetragen, und niemand wird eingeladen.
- **Öffnet sich als Fenster** über der aktuellen Seite, du musst Dateien oder Einstellungen also nicht verlassen.
- **Textwerkzeuge:** übersetzen, umschreiben, korrigieren und zusammenfassen.
- **Bilder:** Erzeugte Bilder landen in deiner Nextcloud und bekommen das Tag `Generated using AI`.
- **Kosten:** Der Preis jeder Antwort wird angezeigt, sofern Mammouth ihn mitliefert.
- **Ein Schlüssel pro Nutzer:** Jeder trägt seinen eigenen Mammouth-API-Schlüssel ein und nutzt sein eigenes Guthaben.
- **Sprachen:** Englisch und 45 weitere Sprachversionen, auch von rechts nach links.

<details>
<summary>Bildschirmfoto von Änderungen, die auf Bestätigung warten</summary>

![Termin und Word-Dokument warten auf Bestätigung, Beispielinhalt](docs/screenshots/actions.png)

</details>

<details>
<summary>Bildschirmfoto der Textwerkzeuge</summary>

![Einen Text übersetzen, Beispielinhalt](docs/screenshots/text.png)

</details>

<details>
<summary>Screenshot des Fensters</summary>

![Assistent als Fenster über der Dateien-App, Beispielinhalt](docs/screenshots/window.png)

</details>

## Voraussetzungen

- Nextcloud 35
- PHP 8.3 oder neuer mit den Erweiterungen `curl` und `zip`
- ein Mammouth-API-Schlüssel je Nutzer, siehe [API-Schlüssel bekommen](#api-schlüssel-bekommen)
- ausgehende HTTPS-Verbindungen vom Server zu `api.mammouth.ai`

## Installation

Lade `ai_sidekick.tar.gz` aus dem [neuesten Release](https://github.com/CodeNotiz/ai_sidekick/releases/latest) herunter. Die Archive mit dem Namen *Source code* laufen nicht ohne vorherigen Build.

### Docker

Ersetze `nextcloud` durch den Namen deines Containers:

```bash
docker cp ai_sidekick.tar.gz nextcloud:/tmp/
docker exec nextcloud tar xzf /tmp/ai_sidekick.tar.gz -C /var/www/html/custom_apps
docker exec nextcloud chown -R www-data:www-data /var/www/html/custom_apps/ai_sidekick
docker exec -u www-data nextcloud php occ app:enable ai_sidekick
```

### Ohne Docker

Im Nextcloud-Ordner ausführen. App-Ordner und Nutzer des Webservers bei Bedarf anpassen:

```bash
sudo tar xzf /pfad/zu/ai_sidekick.tar.gz -C apps
sudo chown -R www-data:www-data apps/ai_sidekick
sudo -u www-data php occ app:enable ai_sidekick
```

## Erste Schritte

### API-Schlüssel bekommen

Die App nutzt die API von [mammouth.ai](https://mammouth.ai/). Jeder Nutzer braucht dort ein eigenes Konto:

1. Registriere dich auf [mammouth.ai](https://mammouth.ai/).
2. Wähle eines der drei Pakete: Starter, Standard oder Expert. Darin ist monatliches API-Guthaben enthalten. Das günstigste Paket wird ab 10 € im Monat beworben, mit Mehrwertsteuer sind es rund 12 € (Stand Dezember 2026). Hier stehen die [aktuellen Preise](https://mammouth.ai/pricing).
3. Öffne in deinem Mammouth-Konto die [API-Einstellungen](https://mammouth.ai/app/account/settings/api) und erstelle einen API-Schlüssel. Dort kannst du auch weiteres Guthaben kaufen.
4. Kopiere den Schlüssel und trag ihn wie unten beschrieben in der App ein. Behandle ihn wie ein Passwort.

### Erster Chat

1. Klick in der Kopfleiste auf das Sprechblasen-Symbol links neben der Glocke. Im App-Menü gibt es keinen Eintrag. Der Assistent öffnet sich als Fenster über der aktuellen Seite. Der Knopf neben dem Schließen-Knopf öffnet ihn als ganze Seite.
2. Trag deinen API-Schlüssel ein. Er wird vor dem Speichern geprüft.
3. Beginne einen Chat.

## Einstellungen für Nutzer

Jeder Nutzer hat seine eigenen Einstellungen:

| Einstellung | Vorgabe | Hinweis |
|---|---|---|
| Modell für Chat und Texte | `mammouth-recommended` | Lässt sich auch pro Chat ändern |
| Modell für Bilder | `gpt-image-2` | |
| Maximale Antwortlänge | 8192 Tokens | 256 bis 128000, manche Modelle erlauben weniger |
| Ordner | `Mammouth` | Bilder landen in einem Unterordner in der Sprache des Nutzers |
| Eigene Anweisungen | leer | Gehen bei jeder Chat-Nachricht mit, gelten nicht für Textwerkzeuge und Bilder |

## Verwaltung

Administratoren finden in den Verwaltungseinstellungen den Bereich *Assistent (API von Mammouth.ai)*. Änderungen werden automatisch gespeichert und gelten für alle Nutzer:

| Einstellung | Vorgabe | Hinweis |
|---|---|---|
| Symbol in der Kopfleiste, Chats, Dateiauswertung, Textwerkzeuge, Bilder, Kalender, Zugriff auf Nextcloud, Änderungen in Nextcloud | an | Einzeln abschaltbar. Abgeschaltete Funktionen sind auch auf dem Server gesperrt, gespeicherte Chats bleiben lesbar |
| Modelle, Antwortlänge und Ordner | siehe oben | Gelten für Nutzer, die selbst nichts anderes eingestellt haben |
| Erlaubte Modelle | alle | Getrennt für Chat und Texte sowie für Bilder. Die Vorgabemodelle sind immer erlaubt. Ist eine Liste gesetzt, müssen neue Modelle von Mammouth dort ergänzt werden |
| Anweisungen für alle Chats | leer | Haben Vorrang vor denen der Nutzer, `{user}` wird zum Anzeigenamen |
| Nutzern eigene Anweisungen erlauben | an | |
| Vorlagen für alle Nutzer | keine | Bis zu 50, sie stehen im Chat neben den eigenen Vorlagen der Nutzer |
| Chat-Titel automatisch erstellen | aus | Braucht pro Chat eine zusätzliche Anfrage vom Guthaben des Nutzers |
| Anzahl der letzten Nachrichten | 0 | 0 schickt den ganzen Verlauf mit |

Einen gemeinsamen API-Schlüssel gibt es nicht. Jeder Nutzer braucht seinen eigenen.

<details>
<summary>Bildschirmfoto der Verwaltungsseite</summary>

![Verwaltungseinstellungen](docs/screenshots/administration.png)

</details>

Außerdem lässt sich die App auf bestimmte Gruppen beschränken:

```bash
php occ app:enable ai_sidekick --groups=familie
```

## Unterstützte Dateien

| Art | Formate |
|---|---|
| Dokumente | PDF, DOCX, ODT |
| Tabellen | XLSX, ODS |
| Präsentationen | PPTX, ODP |
| Text | Textdateien, Markdown, CSV, JSON, XML, Quellcode und Ähnliches |
| Bilder | PNG, JPEG, WebP, GIF, sofern das gewählte Modell Bilder lesen kann |

Möglich sind bis zu 10 Dateien pro Nachricht mit je höchstens 25 MB. Von sehr langen Dateien werden nur die ersten 300.000 Zeichen verwendet, der Chat weist dann darauf hin. Gescannte PDFs brauchen vorher eine Texterkennung (OCR).

## Datenschutz

- Nachrichten, Chatverlauf und angehängte Dateien gehen zur Verarbeitung an `api.mammouth.ai`.
- Beim *Zugriff auf Nextcloud* gehen auch Suchergebnisse und Dateiinhalte aus den ausgewählten Bereichen an `api.mammouth.ai`. Der Zugriff ist aus, bis ein Nutzer ihn einschaltet, und umfasst nur Daten, die dieser Nutzer öffnen darf. Das Verzeichnis der Nextcloud-Nutzer wird nicht durchsucht.
- Der API-Schlüssel wird verschlüsselt gespeichert und nie vollständig an den Browser zurückgeschickt.
- Chats liegen **unverschlüsselt** in der Nextcloud-Datenbank. Sie werden mit dem Nutzerkonto gelöscht.
- Dateien, die ohne Download-Recht freigegeben sind, lassen sich nicht an Mammouth senden.

## Update

### Mit dem Skript

[`scripts/ai-sidekick-update.sh`](scripts/ai-sidekick-update.sh) erledigt bei Docker-Installationen alle Schritte. Es prüft das Paket, sichert die alten App-Dateien und stellt sie wieder her, falls der Austausch fehlschlägt. Leg es auf dem Docker-Host in denselben Ordner wie `ai_sidekick.tar.gz` und gib Paket und Containernamen an:

```bash
bash ai-sidekick-update.sh ai_sidekick.tar.gz nextcloud
```

### Von Hand

```bash
docker cp ai_sidekick.tar.gz nextcloud:/tmp/
docker exec nextcloud rm -rf /var/www/html/custom_apps/ai_sidekick
docker exec nextcloud tar xzf /tmp/ai_sidekick.tar.gz -C /var/www/html/custom_apps
docker exec nextcloud chown -R www-data:www-data /var/www/html/custom_apps/ai_sidekick
docker exec -u www-data nextcloud php occ upgrade
```

Chats und Einstellungen bleiben erhalten. Lösche nur den Ordner und verwende für Updates nicht `occ app:remove`.

### Umstieg von mammouth_assistant

Bis Version 1.6.2 hieß die App-ID `mammouth_assistant`. Für Nextcloud ist `ai_sidekick` eine neue App. Das Update-Skript installiert sie, kopiert Chats, API-Schlüssel, Vorlagen und Einstellungen und schaltet die alte App ab. Von Hand geht es nach dem Entpacken so:

```bash
docker exec -u www-data nextcloud php occ app:enable ai_sidekick
docker exec -u www-data nextcloud php occ ai_sidekick:import-old-app
docker exec -u www-data nextcloud php occ app:disable mammouth_assistant
```

Prüfe danach, ob alles da ist. Dann kannst du die alte App mit ihren Daten löschen. Das lässt sich nicht rückgängig machen:

```bash
docker exec -it -u www-data nextcloud php occ app:remove mammouth_assistant
docker exec -it -u www-data nextcloud php occ ai_sidekick:delete-data --old-app
```

### App entfernen

Beim Deaktivieren und Entfernen der App bleiben alle Chats und Einstellungen in der Datenbank. Um sie ebenfalls zu löschen, führe diesen Befehl aus, **bevor** du die App entfernst. Er fragt nach und lässt sich nicht rückgängig machen. In Nextcloud gespeicherte Dateien bleiben erhalten:

```bash
docker exec -it -u www-data nextcloud php occ ai_sidekick:delete-data
```

## Hilfe bei Problemen

**Das Symbol fehlt in der Kopfleiste.** Lade die Seite mit Strg+F5 neu und prüfe, ob die App für deine Gruppe aktiviert ist.

**„Dieses Modell unterstützt den Zugriff auf Nextcloud möglicherweise nicht.“** Nicht jedes Modell kann Werkzeuge benutzen, und Mammouth listet nicht auf, welche es können. Mit dem Standardmodell `mammouth-recommended` hat es in der Praxis funktioniert (Dezember 2026). Wähle ein anderes Modell oder schalte den Zugriff unter dem Nachrichtenfeld aus.

**Das Fenster bleibt leer.** Vermutlich setzt ein Reverse Proxy `X-Frame-Options: DENY` oder eine strengere `Content-Security-Policy`. Nextcloud selbst sendet `SAMEORIGIN`, das braucht das Fenster. Der Knopf für die ganze Seite funktioniert immer.

**Antworten erscheinen erst am Ende in einem Stück.** Ein Reverse Proxy puffert die Antwort. Die App sendet `X-Accel-Buffering: no`, was Nginx standardmäßig beachtet. Bei anderen Proxys musst du das Puffern eventuell selbst abschalten.

**„Die Antwort hat die maximale Länge erreicht.“** Erhöhe in den Einstellungen die maximale Antwortlänge.

**Mammouth meldet einen Fehler.** Aufgebrauchtes Guthaben, Limits und Ähnliches werden dem Nutzer angezeigt und nicht als Fehler protokolliert. Bei unerwarteten Fehlern eröffne bitte ein [Issue](https://github.com/CodeNotiz/ai_sidekick/issues) mit dem Eintrag aus dem Nextcloud-Protokoll. Entferne vorher API-Schlüssel und persönliche Daten.

## Entwicklung

Das Backend ist in PHP geschrieben, die Oberfläche in Vue 3 mit den Nextcloud-Komponenten. Du brauchst Composer und Node.js ab Version 22:

```bash
git clone https://github.com/CodeNotiz/ai_sidekick.git
cd ai_sidekick
composer install --no-dev
npm install
npm run build
```

`js/` und `vendor/` entstehen beim Build und liegen nicht im Repository. Das Paket packst du vom übergeordneten Ordner aus:

```bash
tar czf ai_sidekick.tar.gz --exclude=node_modules --exclude=.git --exclude=.gitignore --exclude=.github --exclude=docs --exclude=scripts ai_sidekick
```

### Übersetzungen

Jede Sprache hat in `l10n/` eine `.js`- und eine `.json`-Datei mit gleichem Inhalt. Die Übersetzungen sind nicht von Muttersprachlern geprüft, Korrekturen sind daher sehr willkommen. Fehlt eine Sprache, erscheint die App auf Englisch.

## Lizenz

[AGPL-3.0-or-later](COPYING). Der Name Mammouth gehört Mammouth AI und fällt nicht unter diese Lizenz. PDF-Dateien liest die App mit [smalot/pdfparser](https://github.com/smalot/pdfparser) (LGPL-3.0), Markdown für Word- und Excel-Dateien mit [Parsedown](https://github.com/erusev/parsedown) (MIT).
