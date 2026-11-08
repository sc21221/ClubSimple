---
sessionId: session-261108-170502-de9b
---

# Anforderungen

### Ziel
Ein durchsuchbarer Notenkatalog verwaltet auch ausschließlich physisch vorhandene Notensätze und ihre Stimmen. Digitale Dateien liegen in einer Nextcloud und sind über die Anwendung zugänglich.

### Umfang
- Notensätze mit Titel, Komponist, Arrangeur, Verlag, Katalognummer, Genre, Lagerort und Bemerkungen verwalten; außer dem Titel sind Angaben optional.
- Stimmen mit frei wählbarem Instrument/Stimmenbezeichnung, Anzahl physischer Exemplare und Bemerkung verwalten; digitale Dateien sind optional und mehrere Dateien pro Stimme möglich.
- Einzelne PDF-, JPEG- und PNG-Dateien hochladen und herunterladen. Gesamtscans als PDF mit lokaler OCR analysieren; erkannte Instrumente und Seitenbereiche vor dem Zerlegen prüfen und korrigieren. Mehrseitige Stimmen und nicht erkannte Seiten manuell zuordnen.
- Alle angemeldeten Benutzer dürfen lesen und verwalten. Keine öffentliche Freigabe und keine zusätzlichen Rollen.
- Erkennung ist ein Vorschlag, keine Garantie; schlecht lesbare Scans bleiben manuell bearbeitbar. Große Dateien sind durch konfigurierte Upload-, Seiten- und Laufzeitgrenzen beschränkt; bei Überschreitung klare Fehlermeldung statt behaupteter Hintergrundverarbeitung.

# Technisches Design

### Architektur
Analog zu `DepartmentController` und `DepartmentRepository` übernehmen Controller Validierung und CSRF, Repositories die Datenbankzugriffe und Services die Datei- und Scanverarbeitung. `public/index.php` registriert authentifizierte Routen. Der vorhandene `PdfBuilder` erzeugt nur PDFs und ist kein Import- oder OCR-Werkzeug.

```mermaid
graph LR
 Browser --> Controller
 Controller --> Repository --> Datenbank
 Controller --> ScanService --> OCR_PDF_Werkzeuge
 Controller --> StorageService --> Nextcloud_WebDAV
```

### Daten und Verarbeitung
- `scores`: Metadaten des Notensatzes; `score_parts`: Stimmen und physische Anzahl; `score_files`: Dateityp, Originalname, Größe und serverseitig erzeugter WebDAV-Schlüssel mit Verweis auf Stimme oder Gesamtscan. Fremdschlüssel schützen Beziehungen; Dateiinhalte und Zugangsdaten stehen nicht in der Datenbank.
- `ScoreController` bietet Katalogsuche, Detailansicht und CRUD; Dateirouten prüfen Authentifizierung, Zugehörigkeit und CSRF bei Änderungen. Dateidownload erfolgt kontrolliert durch die Anwendung, nicht über öffentliche URLs.
- Ein WebDAV-Service nutzt eine konfigurierte HTTPS-Basisadresse und App-Passwort, erzeugt sichere interne Schlüssel und behandelt Upload, Download und Löschung. Keine benutzerbestimmten Zielpfade, Zugangsdaten oder Dateiinhalte im Log. Upload-Typ anhand des Inhalts prüfen, Größe begrenzen, temporäre Dateien außerhalb von `public/` ablegen und bereinigen.
- Der Scan-Service nutzt lokal `pdftotext` für vorhandenen Text, andernfalls `pdftoppm` und Tesseract für OCR; Instrumentnamen werden heuristisch erkannt. Vorschläge enthalten Seitenbereiche und Kennzeichnung unsicherer Seiten. In der Bestätigungsmaske sind Bereiche und Stimmen frei korrigierbar; erst danach extrahiert `qpdf` die gewählten Seiten als PDFs und lädt sie hoch. Keine OCR-basierte automatische Veröffentlichung ohne Bestätigung.
- Synchrone Verarbeitung erhält konfigurierbare Größen-, Seiten- und Zeitlimits; Abbruch, beschädigte oder verschlüsselte PDFs und fehlende Werkzeuge liefern verständliche Fehler. Temporäre Analysezustände sind benutzerspezifisch und laufen ab. Keine externen OCR-Dienste.
- Datenbank und WebDAV sind nicht atomar: neue Dateien zunächst unter eindeutigen Schlüsseln hochladen, anschließend Datensätze speichern; bei Fehlern kompensierend löschen und nicht entfernte Objekte für Bereinigung protokollieren. Löschungen erst nach erfolgreicher WebDAV-Löschung in der DB abschließen; fehlende Remote-Dateien und Verbindungsfehler sichtbar melden. Gesamtscan bleibt erhalten.

### Betroffene Dateien
- Neu: `src/Controllers/ScoreController.php`, passende Models und Repositories unter `src/Models/` und `src/Repositories/`, WebDAV- und Scan-Services unter `src/Services/`, Templates unter `views/scores/`.
- `public/index.php`, `views/layouts/`, `lang/`: Routen, Navigation und deutsche/englische Texte.
- `database/schema.sql`, `database/DatabaseInitializer.php` sowie neue Migrationen für MariaDB und SQLite; keine automatische Migration bestehender Datenbanken.
- `composer.json`, `.env.example`, `README.md`: WebDAV-Abhängigkeit, Zugangskonfiguration, lokale PDF/OCR-Werkzeuge, Serverlimits und Migration dokumentieren; tatsächliche Geheimnisse nicht einchecken.

### Grenzen
Die Rechte der Nextcloud selbst sind separat zu konfigurieren; Noten- und Urheberrechte müssen vor Digitalisierung und Weitergabe geprüft werden. Synchroner OCR-Betrieb kann trotz Limits an Webserver-Timeouts scheitern; dann bleiben Quelle und Katalog intakt, und der Vorgang muss mit kleineren Scans erneut gestartet werden.

# Validierung

### Prüfungen
- Katalog und physische Stimmen ohne Dateien auf SQLite und MariaDB einschließlich Migrationen, Suche, Bearbeitung und Löschschutz prüfen.
- PDF/JPEG/PNG hochladen und authentifiziert herunterladen; unerlaubte Formate, fremde IDs, CSRF, Größenlimits und WebDAV-Ausfall testen. WebDAV mit Test-Doubles und nach Möglichkeit einer Test-Nextcloud prüfen.
- Mehrseitigen Scan mit erkennbaren und unlesbaren Stimmen prüfen: Vorschläge korrigieren, Seitenbereiche extrahieren, Inhalte und Reihenfolge verifizieren; fehlerhafte PDFs und Zeitüberschreitungen testen.
- Fehler bei Upload, Datenbankschreiben und Löschen simulieren; temporäre Dateien, Wiederholbarkeit und kompensierende Bereinigung überprüfen. Bestehende PHP-Tests und Projekt-Build ausführen.

# Delivery Steps

###   Step 1: Notenkatalog und Stimmenverwaltung aufbauen
Notensätze und physische Stimmen sind ohne digitale Dateien verwaltbar.
- Datenmodell, Initialisierung und Migrationen für beide Datenbanken ergänzen.
- Controller, Models und Repositories nach dem bestehenden Verwaltungsmuster implementieren.
- Katalogsuche, Detailansicht, Navigation und zweisprachige Formulare samt Tests ergänzen.

###   Step 2: Nextcloud-Dateiablage integrieren
Angemeldete Benutzer können einzelne Stimmen-Dateien sicher hochladen und herunterladen.
- WebDAV-Service, Konfiguration und authentifizierte Dateirouten integrieren.
- PDF- und Bildvalidierung, temporäre Ablage, Fehlerbehandlung und konsistente Löschabläufe umsetzen.
- Dateizuordnung und Tests für Berechtigungen, Fehler und Speicherintegration ergänzen.

###   Step 3: Gesamtscans erkennen und aufteilen
PDF-Gesamtscans werden lokal analysiert und nach Benutzerbestätigung in Stimmen aufgeteilt.
- Synchrone OCR- und PDF-Verarbeitung mit Grenzen und sicherem temporärem Analysezustand implementieren.
- Vorschläge, manuelle Korrektur von Stimmen und Seitenbereichen sowie bestätigte Extraktion und Speicherung ergänzen.
- Fehlerfälle und mehrseitige Stimmen testen; Installation, Grenzen und Migration in der Dokumentation beschreiben.