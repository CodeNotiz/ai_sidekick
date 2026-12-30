# Änderungen

[English](CHANGELOG.md) · [Français](CHANGELOG.fr.md)

## 1.8.2 – 2026-12-30

- Der Assistent kann jetzt **Termine anlegen und ändern, Kontakte anlegen und neue Dateien speichern**. Er zeigt vorher alle Angaben, und erst deine Bestätigung ändert etwas. Löschen und Überschreiben ist nicht möglich
- **Antworten als Word-Dokument** (.docx) oder Textdatei speichern, Tabellen auch als **Excel-Datei** (.xlsx)
- Neue Dateien können Word-Dokumente, Excel-, Text-, Markdown- oder CSV-Dateien sein
- Neuer Schalter *Änderungen in Nextcloud* für Administratoren

## 1.7.0 – 2026-12-28

- **Neue App-ID `ai_sidekick`** (bisher `mammouth_assistant`). Für Nextcloud ist das eine neue App. Der sichtbare Name bleibt gleich
- Neuer Befehl `occ ai_sidekick:import-old-app`, der Chats, API-Schlüssel, Vorlagen und Einstellungen aus der alten App kopiert. Das Update-Skript erledigt das automatisch
- `occ ai_sidekick:delete-data --old-app` löscht, was die alte App hinterlassen hat

## 1.6.2 – 2026-12-28

- Die App heißt jetzt „Assistent (API von Mammouth.ai)“ und hat ein eigenes Logo. App-ID, Chats und Einstellungen bleiben gleich
- Neuer Befehl `occ mammouth_assistant:delete-data`, der vor dem Entfernen der App alle Daten löscht
- Die Dateisuche nutzt nur noch öffentliche Schnittstellen von Nextcloud
- Die README erklärt, wie man einen API-Schlüssel bekommt
- Ausführlichere App-Beschreibung, auch auf Französisch und mit Screenshots

## 1.6.0 – 2026-12-28

- Der Assistent kann beim Antworten Kalender, Kontakte und Dateien durchsuchen und Textdateien, PDF und Office-Dokumente lesen. Die Daten wählst du im Chat aus, anfangs ist alles aus. Der Zugriff ist nur lesend
- Antworten zeigen, was nachgesehen wurde. Jede Runde Nachsehen ist eine zusätzliche Anfrage, die angezeigten Kosten enthalten alle
- Administratoren können den Zugriff abschalten

## 1.5.0 – 2026-12-28

- Ein Klick auf das Mammouth-Symbol öffnet den Assistenten als Fenster über der aktuellen Seite, ebenso *Mammouth fragen* in der Dateien-App. Antworten laufen weiter, während das Fenster geschlossen ist
- Termine aus einer Antwort lassen sich nach Prüfung in einen Nextcloud-Kalender übernehmen. Das kostet eine zusätzliche Anfrage vom Guthaben des Nutzers. Administratoren können die Funktion abschalten

## 1.4.0 – 2026-12-27

- Vorlagen für häufig genutzte Anweisungen: eigene anlegen und im Chat in die Nachricht einfügen. Administratoren können Vorlagen für alle bereitstellen
- Chats nach Titel und Nachrichtentext durchsuchen, in der App und über die Nextcloud-Suche. Treffer öffnen sich an der passenden Nachricht

## 1.3.0 – 2026-12-26

- Administratoren können festlegen, welche Modelle erlaubt sind, getrennt für Chat und Texte sowie für Bilder. Die Sperre gilt auch auf dem Server
- Die App wertet die Modellart aus, die Mammouth bei einem Teil der Modelle angibt. Unbrauchbare neue Modelle werden so auch bei unbekanntem Namen ausgeblendet
- Die Modellliste auf der Administrationsseite lädt jetzt ohne eigenen API-Schlüssel

## 1.2.1 – 2026-12-26

- Entscheidungsmodelle wie `d1.3-ultra` und `clef-2` erscheinen nicht mehr in der Chat-Auswahl

## 1.2.0 – 2026-12-26

- Eigene Seite in den Verwaltungseinstellungen
- Kopfleisten-Symbol, Chats, Dateiauswertung, Textwerkzeuge und Bilder lassen sich einzeln abschalten
- Vorgaben für Modelle, Antwortlänge und Ordner
- Anweisungen für alle Chats, eigene Anweisungen der Nutzer lassen sich sperren
- Chat-Titel auf Wunsch automatisch vom Modell erstellen lassen
- Anzahl der mitgeschickten Nachrichten begrenzbar

## 1.1.1 – 2026-12-26

- „Assistent“ unter dem Mammouth-Schriftzug auf der Startseite, in der Sprache des Nutzers

## 1.1.0 – 2026-12-26

- Oberfläche auf Englisch und in 45 weiteren Sprachversionen, auch von rechts nach links
- Symbol in der Kopfleiste links neben der Glocke statt Eintrag im App-Menü
- Mammouth-Logos für helles und dunkles Design
- Erzeugte Bilder bekommen das Tag „Generated using AI“

## 1.0.0 – 2026-12-26

- Erste Version mit Chat, Textwerkzeugen, Dateiauswertung und Bilderzeugung
