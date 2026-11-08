# Anforderungsdokument: Vereinsverwaltungssoftware

**Anwendung:** Clubmanager  
**Autor:** [Reinhard Schiessl](mailto:reinhard.schiessl@gmail.com)  
**Stand der Bestandsaufnahme:** 8. November 2026

Dieses Dokument beschreibt die ursprünglichen Ziele und den anhand des Quellcodes ermittelten Implementierungsstand. „Offen“ bezeichnet Anforderungen oder Einschränkungen, die nicht als vollständig umgesetzt gelten. Es ersetzt keine fachliche Abnahme, Sicherheits- oder Datenschutzprüfung.

## 1. Projektziele

Die webbasierte Vereinsverwaltung für den Musikverein Denkendorf soll Mitglieder- und Beitragsdaten zentral verwalten, wiederkehrende Auswertungen und die Vorbereitung des Beitragseinzugs unterstützen und die Vereinsarbeit vereinfachen.

## 2. Funktionale Anforderungen und Stand

### 2.1 Anmeldung und Benutzerverwaltung

- Anmeldung mit E-Mail und Passwort, optional „Angemeldet bleiben“, Abmeldung und Sprachauswahl Deutsch/Englisch. Bei der Anmeldung wird die Sitzungs-ID erneuert; gelöschte Benutzer verlieren den Zugriff auf geschützte Bereiche.
- Administratoren können Benutzer anlegen, bearbeiten und löschen. Neue und geänderte Passwörter müssen mindestens acht Zeichen lang sein; bestehende Passwörter bleiben gültig.
- Pro Benutzer ist eine Rolle auswählbar: Administrator, Kassenwart, Schriftführer, Benutzer, Vorstand oder Dirigent. Die Administratorrolle vergibt Administratorrechte.
- **Einschränkung:** Die übrigen Rollen erhalten derzeit keine unterschiedlich abgestuften Berechtigungen. Mitglieder, SEPA und Berichte sind für angemeldete Benutzer zugänglich; Benutzerverwaltung, Vereinsdaten und Journal sind Administratoren vorbehalten. Ein fein abgestuftes Rollen- und Rechtekonzept bleibt offen.

### 2.2 Dashboard

Das Dashboard zeigt Vereinsname und Vorsitzenden, die Anzahl aktiver Mitglieder und Beitragsklassen, eine Zusammenfassung des letzten SEPA-Laufs, Statusverteilung sowie Vorschauen auf Geburtstage und Jubiläen.

### 2.3 Mitglieder

- Mitglieder können angelegt, angezeigt, bearbeitet, archiviert und unter Bedingungen gelöscht werden. Verwaltet werden persönliche Daten, Anschrift und Kontakt, Mitgliedsart und Status, Eintritts- und optionales Austrittsdatum, Rechnungskennzeichen sowie Bankdaten.
- Die Mitgliederliste bietet Suche nach Namen, E-Mail, Ort und Straße, Filter nach Status und Beitragsklasse, Sortierung und Seitenwechsel. Name, Alter, Eintrittsdatum, Mitgliedsart und Status sind sortierbar.
- Die Bearbeitung gliedert sich in persönliche Daten, Anschrift und Kontakt, Vereinszugehörigkeit, Bankverbindung, Beitragsklassen, Abteilungen, Funktionen und Ereignisse. Die Detailansicht zeigt die Zuordnungen und Buchungshistorie.
- Archivieren setzt den Status auf `Inaktiv` und ergänzt gegebenenfalls das Austrittsdatum. Bei vorhandenen Beitragszuordnungen oder -buchungen ist das endgültige Löschen gesperrt.
- Eine Datenauskunft als JSON oder PDF und eine Anonymisierung sind vorhanden. **Offen:** Die Auskunft enthält nicht alle Zuordnungen und Auditdaten; die Anonymisierung entfernt nicht alle personenbezogenen Angaben und frühere Werte können im Audit verbleiben. Vollständigkeit und Aufbewahrungspflichten sind vor produktivem Einsatz zu prüfen.

### 2.4 Beitragsklassen

Beitragsklassen mit Name, Beschreibung, Betrag, Währung, Abrechnungszyklus, Altersgrenzen und Aktivstatus können verwaltet werden. Ein Mitglied kann mehrere Klassen mit Gültigkeitszeitraum und optional abweichendem Betrag erhalten; die Klasse einer vorhandenen Zuordnung kann geändert werden. Referenzierte Klassen sind gegen Löschen geschützt. Die Verwaltungsliste ist sortierbar.

### 2.5 Abteilungen

Abteilungen werden mit einem Namen angelegt, umbenannt und gelöscht. Mitglieder können keiner oder mehreren Abteilungen zugeordnet werden, jeweils einmal pro Abteilung und Mitglied, mit optionalem Datum und Beschreibung. Zuordnungen können entfernt werden; die Abteilungsliste bietet eine Mitgliederansicht mit Datum und Beschreibung. Zugeordnete Abteilungen können erst nach Entfernung ihrer Zuordnungen gelöscht werden.

### 2.6 Funktionen

Vereinsfunktionen wie Vorstand, Dirigent oder Kassier werden unabhängig von Benutzerrollen mit einem Namen verwaltet. Mitglieder können mehrere Zuordnungen mit verpflichtendem Startdatum, optionalem Enddatum und Beschreibung erhalten; mehrere Zeiträume je Funktion sind möglich. Die Verwaltung zeigt aktuelle Mitglieder einschließlich der Grenztage sowie eine Historie bereits begonnener Zuordnungen. Zukünftige und entfernte Zuordnungen erscheinen nicht in der Historie. Zugeordnete Funktionen sind gegen Löschen geschützt.

### 2.7 Ereignisse

Ereignisse wie Jubiläen oder Ehrungen werden mit einem Namen verwaltet. Mitgliedern können Ereignisse mehrfach mit verpflichtendem Ereignisdatum und optionaler Beschreibung zugeordnet und wieder entfernt werden. Eine Mitgliederliste je Ereignis zeigt die Zuordnungen. Zugeordnete Ereignisse sind gegen Löschen geschützt.

Abteilungen, Funktionen, Ereignisse und Beitragsklassen befinden sich im Menü „Verwaltung“; ihre Listen sind sortierbar.

### 2.8 SEPA-Lastschriften und offene Posten

- Eine Vorschau unterstützt Fälligkeitsdatum und Verwendungszweck sowie die altersabhängige Prüfung und gegebenenfalls Umgruppierung von Beitragsklassen. Bei fehlender passender Klasse erfolgt keine Umstellung.
- Der Lauf erzeugt eine `pain.008.001.02`-XML-Datei und offene Beitragsbuchungen. Aktive Beitragsbeträge werden je Mitglied für die Lastschrift summiert; die Buchungen entstehen je Beitragsklasse. Ein PDF-Bericht steht für den letzten Lauf der aktuellen Sitzung zur Verfügung.
- Offene Beitragsbuchungen können einzeln oder gesammelt ausgewählt und mit dem aktuellen Datum als bezahlt markiert werden. Die Liste enthält auch offene Buchungen ohne SEPA-Herkunftskennung. Ein erzeugter Lauf ist keine Bestätigung des Bankeingangs.
- Laufkennung und Buchungen werden gespeichert; Altbuchungen können ohne Laufkennung vorliegen. **Einschränkung:** Die aktuelle Ansicht der offenen Posten gruppiert nicht nach Lauf und bietet dort keine Löschschaltfläche. Die Historie fasst nach Fälligkeitsdatum und Status zusammen, nicht nach Lauf-ID. Eine serverseitige Löschfunktion erlaubt das Entfernen eines Laufs nur bei ausschließlich offenen Buchungen; sie storniert keinen Bankauftrag und entfernt keine XML-Datei.
- **Fachlich offen:** Wiederholte Läufe können erneut offene Buchungen erzeugen; der Abrechnungszyklus wird bei der Betragsbildung nicht berücksichtigt. Die Mandatsreferenz wird aus der Mitglieds-ID und das Signaturdatum aus dem Eintrittsdatum abgeleitet; eine eigene Mandats- und Unterschriftenerfassung ist nicht vorhanden. Vor tatsächlichem Einzug Bank- und Mandatsvoraussetzungen prüfen.
- XML-Datei und mögliche Altersumgruppierung entstehen außerhalb der Buchungstransaktion und werden bei deren Fehlschlag nicht automatisch zurückgesetzt.

### 2.9 Berichte

Geburtstagslisten lassen sich nach Zeitraum oder Monat und auf runde Geburtstage filtern. Jubiläumslisten basieren auf dem Eintrittsdatum und sind nach Zieljahr und Jubiläumsstufen filterbar. Beide Listen können als CSV und PDF exportiert werden. Die Jubiläums- und Altersstufen sind im Code vorgegeben und nicht über eine Verwaltungsoberfläche konfigurierbar.

### 2.10 Vereinsstammdaten und Journal

Administratoren pflegen Vereinsname, Vorsitzenden, Anschrift, Kontakt- und Bankdaten einschließlich Gläubiger-ID. Der Name des Kreditinstituts darf bis zu 100 Zeichen enthalten.

Ein administratives Journal zeigt protokollierte Änderungen mit Benutzer, Zeitpunkt, Aktion und alten beziehungsweise neuen Werten sowie Filtermöglichkeiten. **Offen:** Eine revisionssichere, manipulationsgeschützte und vollständige Protokollierung aller Änderungen ist nicht nachgewiesen.

## 3. Nicht-funktionale Anforderungen und Grenzen

- **Bedienung:** Browseroberfläche mit Bootstrap; Deutsch und Englisch werden unterstützt.
- **Sicherheit:** Passwort-Hashes, Sitzungen und CSRF-Prüfungen sind implementiert. HTTPS und geeignete Cookie- und Serverkonfiguration müssen im Betrieb sichergestellt werden. Debug-Ausgaben sind nur bei `APP_DEBUG=true` eingeschaltet; serverseitig sollte `display_errors` ebenfalls deaktiviert sein.
- **Offene Sicherheitsfragen:** abgestufte Berechtigungen, Anmeldedrosselung, serverseitige Befristung von Remember-me-Tokens, Schutz vor CSV-Formelinjektion und restriktive Rechte für SEPA-Dateien. Demo-Zugänge mit bekannten Passwörtern dürfen nicht öffentlich eingesetzt werden.
- **Datenschutz:** Die vorhandenen Auskunfts- und Anonymisierungsfunktionen allein belegen keine DSGVO-Konformität; Umfang, Protokolle und Aufbewahrungsfristen müssen geprüft werden.
- **Performance und Benutzerfreundlichkeit:** Schnelle Reaktion und einfache Bedienbarkeit bleiben Ziele; verbindliche Messwerte und eine entsprechende Abnahme liegen hier nicht vor.
- **Logging:** Ein eigener PHP-Logger schreibt strukturierte, Serilog-kompatible CLEF-Logs; eine Serilog-Bibliothek ist nicht Voraussetzung. Pfad und Log-Level sind konfigurierbar.

## 4. Technische Umsetzung und Betrieb

- PHP ab 8.2, PDO und `mbstring`; Datenbanktreiber für MariaDB/MySQL beziehungsweise SQLite sind erforderlich. Die Anwendung verwendet eine eigene MVC-Struktur mit Controllern, Models, Repositories, Services und PHP-Templates sowie Composer-Autoloading.
- MariaDB/MySQL und SQLite werden unterstützt. Neue SQLite-Dateien werden initialisiert und können Demo-Daten erhalten; bestehende Datenbanken werden nicht automatisch migriert. MariaDB benötigt die Einrichtung des Schemas und eines Benutzerkontos separat.
- Für den Betrieb muss der Dokumentenstamm auf `public/` zeigen. Konfiguration, Datenbankdateien, Logs und SEPA-Dateien dürfen nicht öffentlich abrufbar sein. Deployment, Sicherungen und Migrationen sind in der [README](README.md) beschrieben.

## Anhang: Datenbankschema

Maßgeblich für Neuinstallationen sind [`database/schema.sql`](database/schema.sql) für MariaDB/MySQL und [`database/DatabaseInitializer.php`](database/DatabaseInitializer.php) für SQLite. Die Dateien unter `database/migrate_*.sql` enthalten Migrationen für bestehende Datenbanken; vor deren Anwendung Datenbank sichern und den vorhandenen Schemazustand prüfen. Ein Schemaimport aktualisiert bestehende Tabellen nicht automatisch.

| Tabelle | Zweck |
| --- | --- |
| `clubs` | Vereins- und Gläubigerstammdaten |
| `users` | Benutzer, Rolle, Administratorflag und Sprache |
| `members` | Mitglieds-, Kontakt- und Bankdaten |
| `fee_classes`, `member_fee_classes` | Beitragsklassen und Mitgliedszuordnungen |
| `membership_fees`, `sepa_runs` | Beitragsbuchungen und SEPA-Läufe |
| `departments`, `member_departments` | Abteilungen und Mitgliedszuordnungen |
| `club_functions`, `member_functions` | Vereinsfunktionen und Zeiträume |
| `events`, `member_events` | Ereignisse und Mitgliedszuordnungen |
| `audit_logs` | Änderungsprotokoll |