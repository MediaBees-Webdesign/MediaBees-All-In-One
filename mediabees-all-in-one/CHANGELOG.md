# Changelog – MediaBees All In One

Alle Änderungen am Plugin werden hier dokumentiert.
Versionierung nach [Semantic Versioning](https://semver.org/lang/de/):

- **Patch** (1.0.**x**): Fehlerbehebungen
- **Minor** (1.**x**.0): neue Funktionen oder Module, abwärtskompatibel
- **Major** (**x**.0.0): Änderungen, die bestehende Einstellungen/Daten betreffen

Bei jeder neuen Version anpassen:
1. `Version:` im Kopf von `mediabees-all-in-one.php`
2. Konstante `MBAIO_VERSION` in `mediabees-all-in-one.php`
3. Konstante `MBAIO_VERSION` in `uninstall.php`
4. `Stable tag:` in `readme.txt` + Eintrag in dieser Datei
5. Veröffentlichen: auf GitHub (`MediaBees-Webdesign/MediaBees-All-In-One`) unter *Releases → Draft a new release* den Tag `vX.Y.Z` anlegen, den Eintrag aus dieser Datei als Text einfügen und die ZIP `mediabees-all-in-one-X.Y.Z.zip` (Ordner `mediabees-all-in-one/` darin) anhängen, dann *Publish release*. Ab dann bieten alle Websites das Update an.

## [1.77.2] – 2026-12-19

### Backup-Zeitplan auch mit WPvivid Pro (Connector)
- Mit WPvivid Pro schaltet Pro den Free-Zeitplan sofort wieder ab. `/backup-start` mit `set_schedule` legt dort jetzt einen eigenen Pro-Zeitplan an (ID `wpvivid_schedule_event_mbaio`, Dateien + Datenbank, nur auf den Cockpit-Speicher, Startzeit vom Cockpit) und prüft ihn in der Datenbank und im WP-Cron.
- Gibt es in Pro schon einen aktiven Plan „Dateien + Datenbank“ auf einen Speicher, gilt dieser; ein eigener Plan wird dann nicht angelegt bzw. wieder entfernt.
- Wie in WPvivid Pro selbst schaltet ein aktiver Normal-Zeitplan die inkrementellen Zeitpläne ab (Pro kennt nur das eine oder das andere).
- Stand und `diag` melden auf Pro-Seiten den Pro-Zeitplan (`pro`, `pro_incremental`, `pro_schedule`).
- Connector-Version 1.13.2.

## [1.77.1] – 2026-12-19

### Backup-Zeitplan mit eigener Startzeit (Connector)
- `/backup-start` mit `set_schedule: true` nimmt jetzt `start_at` (Unix-Zeit des nächsten Laufs). Das Cockpit verteilt die Zeiten im 10-Minuten-Takt, damit nicht alle Seiten Montag 00:00 gleichzeitig sichern. WPvivid selbst kennt in der Free-Version keine Startzeit.
- Der Zeitplan wird vom Connector selbst geschrieben und danach direkt in der Datenbank geprüft (Option `wpvivid_schedule_setting`, Ziel nur Speicher, WP-Cron-Eintrag). Klappt etwas nicht, kommt der Grund als `schedule_error` zurück statt nur „ließ sich nicht setzen“.
- GET/POST liefern zusätzlich `diag` (Object-Cache, WP-Cron aus, Speicher und Zeitplan laut Datenbank, nächster Cron-Lauf) zur Fehlersuche.
- Connector-Version 1.13.1.

## [1.77.0] – 2026-12-19

### Backup jetzt starten (Connector)
- Neuer Endpunkt `/backup-start` (gleiche Token-Prüfung wie `/backup-remote`). **POST** legt über WPvivids PHP-Klassen ein Backup (Dateien + Datenbank) an, das nur auf den Speicher „MediaBees Storage Box“ (SFTP, WebDAV oder S3) geht, und startet es per WP-Cron im Hintergrund. Die Antwort kommt sofort. WPvivids Admin-JavaScript wird nicht gebraucht.
- Benutzt WPvivids **neue Backup-Engine** (`WPvivid_Backup_Task_2`, `backup2`, wie die Oberfläche von WPvivid 0.9.1xx). Die alte Engine bricht dort mit „usort(): … null given“ ab. Fehlt die neue Engine, bleibt die alte als Rückfall.
- Optional `set_schedule: true` schaltet zusätzlich den WPvivid-Zeitplan ein (Standard wöchentlich, Dateien + Datenbank, nur Speicher), `frequency` wählt einen anderen Rhythmus, `start: false` setzt nur den Zeitplan.
- **GET** liefert Zeitplan (`enabled`, `recurrence`, `next_start`, `remote`/`local`), den gefundenen Speicher und den Stand des letzten oder laufenden Backups (`task`).
- Läuft schon ein Backup, kommt `already: true` statt eines zweiten Starts. Fehlt der Speicher, kommt `no_remote: true`.
- Connector-Version 1.13.0. Hinweis: Die internen Versionen 1.75.0/1.75.1 (Backup-Start ohne die Änderungen von 1.75.0 bis 1.76.1) wurden nie veröffentlicht und sind hierin aufgegangen.

## [1.76.1] – 2026-12-18

### SEO: keine E-Mail-Adressen in der automatischen Beschreibung
- Hat eine Seite keine eigene Meta-Description, erzeugt das SEO-Modul sie aus dem Seitentext. Sätze mit einer E-Mail-Adresse werden dabei jetzt weggelassen – vorher stand die Adresse unverschleiert in der Meta-Description und der Social-Media-Vorschau im Quelltext (die E-Mail-Verschleierung lässt diese Angaben bewusst unverändert).
- Die Vorschau im SEO-Kasten des Editors zeigt die automatische Beschreibung genauso.
- Selbst eingetragene Beschreibungen bleiben unverändert.

## [1.76.0] – 2026-12-18

### Optimierungen: Wartungsseite bei Updates
- Während WordPress, Plugins oder Themes aktualisiert werden, sehen Besucher statt der englischen Meldung „Briefly unavailable for scheduled maintenance“ jetzt eine **deutsche Wartungsseite** im Design der Anmeldeseite: Logo, Markenfarbe, Überschrift „Gleich sind wir wieder da“ und der Hinweis, dass sich die Seite automatisch neu lädt.
- Die Seite meldet Suchmaschinen „gleich wieder da“ (Status 503) und lädt sich von selbst neu, sobald das Update fertig ist. Sie ist eigenständig (nichts von außen) und funktioniert auch, während MB All-In-One selbst aktualisiert wird.
- Neue Karte **„Wartungsseite bei Updates“** in den Optimierungen: Schalter, eigene Überschrift (optional) und „Vorschau ansehen“. Standardmäßig an (wirkt, wenn das Modul Optimierungen eingeschaltet ist), auch im MediaBees-Standard.
- Technisch: die WordPress-Datei `wp-content/maintenance.php`. Eine vorhandene fremde Datei (anderes Plugin, Hoster) bleibt unverändert; beim Ausschalten, Deaktivieren oder Löschen des Plugins wird die eigene Datei entfernt.

## [1.75.0] – 2026-12-17

### Dashboard: 404-Seite und SSL-Zertifikat
- Neue Zeile **„404-Seite“** (SEO & Inhalte): prüft, ob im Elementor Theme Builder eine eigene 404-Vorlage veröffentlicht ist und eine Anzeigebedingung hat. Fehlt sie, ist sie nur ein Entwurf oder ohne Bedingung, gibt es einen gelben Hinweis mit Link. Ohne Elementor Pro bleibt die Zeile grau.
- Neue Zeile **„SSL-Zertifikat“** (Sicherheit & Schutz): Gültig bis wann und von wem; gelb ab 14 Tagen vor Ablauf oder ohne HTTPS, rot bei abgelaufenem oder ungültigem Zertifikat. Wird einmal am Tag und bei „Neu prüfen“ geprüft – direkt vom eigenen Server, ohne externen Dienst.
- Beide Zeilen gehen wie alle anderen automatisch ans Cockpit.
- Go-Live-Checkliste: neuer Punkt **„Eigene 404-Seite angelegt (Elementor)“** (Design) – jetzt 25 Punkte.

### Spamschutz: E-Mail-Adressen verschleiern
- Neuer Schalter: E-Mail-Adressen und E-Mail-Links im Seiteninhalt (auch Elementor-Header und -Footer) werden im Quelltext als HTML-Zeichencodes ausgegeben. Besucher und Screenreader sehen sie ganz normal, Links bleiben anklickbar. Ohne JavaScript und ohne Bilder; Formulare, Skripte, Schema-Daten und Telefonnummern bleiben unverändert.
- Für Neuinstallationen standardmäßig aus, im MediaBees-Standard an. **Mit diesem Update einmalig auf allen Websites eingeschaltet** (auch wenn eine spätere Version direkt installiert wird).

### Datenschutz: Sammel-Shortcode
- Neuer Shortcode **`[mb_datenschutz]`** gibt die Datenschutz-Abschnitte aller eingeschalteten Module aus (Statistik, Barrierefreiheit), `ueberschrift="h2…h6|keine"` wie gewohnt.
- `[mb_datenschutz_statistik]` und `[mb_datenschutz_barrierefreiheit]` funktionieren weiter. Steht einer davon zusätzlich auf derselben Seite, lässt der Sammel-Shortcode diesen Abschnitt weg – kein doppelter Text.
- Die Prüfung „Datenschutzerklärung vollständig“ erkennt den Sammel-Shortcode und schlägt ihn vor.

### Connector
- Connector-Version 1.12.0 – das Cockpit erkennt daran Websites mit dem WebDAV-Weg für Backups (seit 1.74.0).

## [1.74.0] – 2026-12-12

### Backup-Ziel: automatischer Port-Test und WebDAV-Ausweg
- Der Endpunkt `/backup-remote` testet jetzt zuerst, ob der SFTP-Port zur Hetzner Storage Box (23) von dieser Website aus offen ist. Offen: wie bisher SFTP.
- Gesperrt (z. B. bei IONOS): Mit **WPvivid Pro** wird automatisch ein WebDAV-Speicher „MediaBees Storage Box WebDAV“ (HTTPS, Port 443) angelegt. Ohne Pro kommt die Antwort `needs_pro` mit Klartext-Meldung.
- Neues optionales Feld `type` (`auto` Standard, `sftp`, `webdav`); die Antwort nennt den gewählten `type` und `port_open`.

## [1.73.1] – 2026-12-08

### llms.txt: eigene Inhaltstypen
- Unter SEO → „Inhalte in der llms.txt“ stehen jetzt neben Seiten und Beiträgen auch die **eigenen Inhaltstypen** zur Auswahl (z. B. aus ACF). Ausgewählte Typen erscheinen in der llms.txt als eigener Abschnitt mit ihrem Namen (z. B. „## Referenzen“) und mit Volltext in der llms-full.txt.
- Standard bleibt Seiten und Beiträge – neue Inhaltstypen werden nicht automatisch aufgenommen.
- Die SEO-Einstellungen werden erst zwischengespeichert, wenn WordPress vollständig geladen ist, damit spät registrierte Inhaltstypen nie aus der Auswahl fallen.

## [1.73.0] – 2026-12-08

### SEO für eigene Inhaltstypen
- Das SEO-Modul unterstützt jetzt neben Seiten und Beiträgen **alle öffentlichen Inhaltstypen mit Bearbeitungsoberfläche** – z. B. aus **Advanced Custom Fields**, CPT UI oder WooCommerce-Produkte:
  - **SEO-Box** im Editor (Titel, Beschreibung, Fokus-Keyword, Social Media, noindex …) mit Analyse.
  - **SEO-Spalte** in der Liste des Inhaltstyps.
  - **SEO-Übersicht:** eigener Reiter je Inhaltstyp (mit Anzahl), direkt bearbeitbar.
  - **Frontend:** SEO-Titel, Meta-Description, Canonical, noindex und Open Graph wie bei Seiten.
  - Import/Export zu Yoast und Rank Math berücksichtigt die Inhaltstypen ebenfalls.
- Ausgenommen: Medien, Elementor-Vorlagen und nicht öffentliche Inhaltstypen. Über den Filter `mbaio_seo_post_types` lässt sich die Liste anpassen.
- Die SEO-Felder werden jetzt spät registriert, damit auch Inhaltstypen erfasst werden, die ACF & Co. erst während des Ladens anlegen.

## [1.72.0] – 2026-12-08

### Connector: Ein-Klick-Login aus dem Cockpit
- Neuer Endpunkt **`/login-link`** (POST, Token im Header): Das Cockpit fordert einen **Einmal-Link** an und öffnet ihn im Browser – damit ist man ohne Passwort als **„mediabees“** im WordPress-Backend angemeldet.
  - Der Link gilt **60 Sekunden** und **nur einmal**, gespeichert wird nur ein Hash des Codes (256 Bit zufällig).
  - Angemeldet wird ausschließlich das Agentur-Konto „mediabees“ (bzw. die Konten aus `MBAIO_AGENCY_USERS`), und nur, wenn es Administrator ist.
  - Nur über **HTTPS**.
  - Optional bestimmt das Cockpit die Zielseite im Backend (`redirect`, z. B. `plugins.php`); fremde Adressen werden verworfen.
  - Jede Anmeldung steht im **Aktivitätsprotokoll** als „Angemeldet über das Cockpit“ mit dem Namen des Cockpit-Nutzers, außerdem im Connector-Protokoll (Diagnose).
- `/status` meldet neu `login_link` (verfügbar ja/nein, Grund, Konto), damit das Cockpit den Knopf passend anzeigen kann.
- Neuer Schalter **„Ein-Klick-Login aus dem Cockpit“** unter Connector → Optionen. **Standardmäßig an** (bewusste Ausnahme), Hinweis bei fehlendem HTTPS oder fehlendem Konto „mediabees“.
- Connector-Version **1.11.0**.

### Connector: Bremse gegen falsche Tokens
- Nach **20 falschen Tokens** von einer IP innerhalb von 15 Minuten wird diese IP für **15 Minuten** gesperrt (Antwort 429), auch für einen richtigen Token. `/ping` bleibt erreichbar. Die Sperre wird im Connector-Protokoll vermerkt.

## [1.71.2] – 2026-12-08

### Neuinstallation ohne eingeschaltete Module
- Bei einer **Neuinstallation** ist jetzt auch das Modul **SEO** aus. Damit startet kein Modul mehr von selbst – eingeschaltet wird einzeln oder per „MediaBees-Standard anwenden“ (SEO ist dort enthalten).
- **Bestehende Websites** bleiben unverändert: Wo SEO an ist, bleibt es an.

## [1.71.1] – 2026-12-08

### Connector: Backup-Ziel abgesichert
- Wirft WPvivid beim Lesen oder Einrichten des Backup-Speichers (`/backup-remote`) einen Fehler, z. B. bei einem SFTP-Problem, antwortet der Connector jetzt mit `success: false` und der Fehlermeldung (`WPvivid-Fehler: …`, max. 300 Zeichen).
- Vorher hätte so ein Fehler die Anfrage abstürzen lassen. Weil der Connector im Fehlerprotokoll stand, hätte der Absturzschutz das Modul **Connector** abgeschaltet – die Website wäre vom Cockpit getrennt gewesen, bis es jemand im Backend wieder einschaltet.

## [1.71.0] – 2026-12-07

### Connector: Backup-Ziel vom Cockpit aus setzen
- Neuer Endpunkt **`/backup-remote`** (GET/POST, Token wie alle Connector-Routen): Das Cockpit trägt in WPvivid einen SFTP-Speicher **„MediaBees Storage Box“** ein oder aktualisiert ihn, setzt ihn als Standard-Speicher und schickt die geplanten Sicherungen dorthin.
- Beim Eintragen testet WPvivid die Verbindung und legt den Zielordner an; schlägt das fehl, bleibt alles wie vorher.
- Erlaubt sind nur Server der Hetzner Storage Box (`*.your-storagebox.de`), damit ein gestohlener Token Backups nicht umleiten kann (Filter `mbaio_backup_remote_host_pattern`).
- GET zeigt die SFTP-Speicher (ohne Passwörter) und ob der Zeitplan lokal oder an den Speicher sichert.

## [1.70.0] – 2026-12-04

### Update-Mails abschalten als Standard
- **„Update-Mails abschalten“** (Optimierungen → Deaktivieren) ist jetzt standardmäßig an.
- **Bestehende Websites:** Das Update auf 1.70.0 schaltet es einmalig überall ein, auch dort, wo es bisher aus war. Wer es danach wieder ausschaltet, behält „aus“ – spätere Updates ändern daran nichts.
- Fehlgeschlagene und kritische Updates werden weiter per E-Mail gemeldet.
- Das Modul **Optimierungen** selbst wird nicht eingeschaltet; alle übrigen Einstellungen bleiben, wie sie sind.

## [1.69.0] – 2026-12-04

### Dashboard: Debug-Modus und inaktive Plugins
- Neue Zeile **„Debug-Modus“** (Sicherheit & Schutz):
  - **Rot**, wenn PHP-Fehler Besuchern angezeigt werden (`WP_DEBUG` mit `WP_DEBUG_DISPLAY`).
  - **Rot**, wenn die `debug.log` öffentlich abrufbar ist – darin können Serverpfade und Daten stehen. Geprüft wird per Abruf der eigenen Website (1 Stunde zwischengespeichert, „Neu prüfen“ prüft sofort).
  - **Gelb**, wenn die `debug.log` größer als 50 MB ist.
  - Mit Knopf **„debug.log löschen“** direkt in der Zeile (WordPress legt sie bei der nächsten Meldung neu an). Ein eigener Pfad aus `WP_DEBUG_LOG` wird berücksichtigt.
- Neue Zeile **„Inaktive Plugins“** (Sicherheit & Schutz): gelb, wenn deaktivierte Plugins noch installiert sind – mit Namen und Link zur Liste der inaktiven Plugins.
- Beide Zeilen stehen auch im Zustandsbericht fürs Cockpit; „Debug-Modus“ rot zählt in der roten Problemzahl.

### Optimierungen: Update-Mails abschalten
- Neuer Schalter **„Update-Mails abschalten“** (Karte „Deaktivieren“): keine E-Mails mehr bei erfolgreichen automatischen Updates von Plugins, Themes und WordPress und keine Hinweise „WordPress-Update verfügbar“. Fehlgeschlagene und kritische Updates werden weiter gemeldet.
- Standardmäßig aus, im MediaBees-Standard enthalten.

## [1.68.0] – 2026-12-04

### PHP 8.0 als Mindestversion
- Das Plugin läuft wieder ab **PHP 8.0** (bisher 8.2), damit es auch auf Websites eingebaut werden kann, deren PHP noch aktualisiert wird. Der Code nutzt keine Funktionen, die erst ab PHP 8.1 gibt.
- Wichtig: PHP 8.0 und 8.1 bekommen keine Sicherheitsupdates mehr – die Umstellung beim Hoster bleibt nötig.

### Neue Prüfung: PHP-Version
- Neue Zeile **„PHP-Version“** im Dashboard (Recht & Technik), auch im Zustandsbericht fürs Cockpit:
  - **Rot**, wenn die PHP-Version keine Sicherheitsupdates mehr bekommt (zählt in der roten Problemzahl der Leiste).
  - **Gelb** in den letzten 90 Tagen vor dem Ende der Sicherheitsupdates (PHP 8.2: bis 31.12.2026).
  - **Grün** mit Datum, bis wann es Sicherheitsupdates gibt.
- Der Hinweis nennt die Version, auf die umgestellt werden sollte (älteste Version mit mindestens einem Jahr Sicherheitsupdates, aktuell PHP 8.3).
- Die Daten stammen von php.net und stehen im Plugin; neue PHP-Versionen kommen mit Plugin-Updates dazu.

## [1.67.0] – 2026-11-27

### Modernes Login-Design als Standard
- Das **moderne Login-Design** (Optimierungen → Anmeldeseite) ist jetzt standardmäßig an – bewusste Ausnahme von der Regel „neue Funktionen aus“.
- **Bestehende Websites:** Das Update auf 1.67.0 schaltet es einmalig überall ein, auch dort, wo es bisher aus war. Wer es danach wieder ausschaltet, behält „aus“ – spätere Updates ändern daran nichts.
- Eine eigene Login-Farbe und alle übrigen Einstellungen bleiben erhalten; ohne eigene Farbe kommt sie wie bisher automatisch aus Elementor.
- Das Modul **Optimierungen** selbst wird nicht eingeschaltet. Ist es aus, bleibt der Login unverändert, bis das Modul eingeschaltet wird.
- Hinweis: Websites mit einem anderen Login-Gestaltungs-Plugin bitte nach dem Update kurz prüfen.

## [1.66.1] – 2026-11-27

### Stammdateien: eine Ansicht statt zwei
- Die robots.txt erscheint nur noch an einer Stelle (Karte „robots.txt“):
  - **Eigene robots.txt aus:** Anzeige „Aktuelle robots.txt“ – so, wie sie ausgeliefert wird, inklusive KI-Regeln.
  - **Eigene robots.txt an:** nur der Editor; darunter grau und nur lesbar der Block, den die KI-Regeln automatisch anhängen.
  - Beim Umschalten wechselt die Ansicht sofort, ohne Neuladen.
- Die zusätzliche Vorschau in der Karte „KI-Crawler“ ist entfernt (dort jetzt ein Link nach oben).
- Kommentar im KI-Block auf kürzere Zeilen umgebrochen.

## [1.66.0] – 2026-11-27

### KI-Crawler-Regeln (Stammdateien)
- **Neue Karte „KI-Crawler“** im Modul Stammdateien. Ist der Schalter an, hängt das Plugin einen markierten Block an die robots.txt an (`# BEGIN/END MB All-In-One KI-Regeln`) – der eigene robots.txt-Text bleibt unverändert. Funktioniert mit der robots.txt von WordPress und mit der eigenen aus dem Editor.
- **Content Signals:** In jeder Gruppe (auch `User-agent: *`) wird ein `Content-Signal` ergänzt, sofern dort noch keins steht. Der Block enthält den Hinweis auf den Nutzungsvorbehalt nach Art. 4 DSM-Richtlinie (§ 44b UrhG).
- **Drei Voreinstellungen:**
  - *Empfohlen: KI-Training sperren* – `search=yes, ai-input=yes, ai-train=no`, gesperrt werden GPTBot, ClaudeBot, Google-Extended, Applebot-Extended, CCBot, Bytespider, meta-externalagent, cohere-training-data-crawler. Suche und KI-Antworten (ChatGPT-Suche, Claude, Perplexity) bleiben erlaubt.
  - *Alles erlauben* – `ai-train=yes`, keine Sperren.
  - *Alle KI-Bots sperren* – zusätzlich KI-Suche und Abruf (OAI-SearchBot, ChatGPT-User, Claude-SearchBot, Claude-User, PerplexityBot, Perplexity-User, meta-externalfetcher, DuckAssistBot, MistralAI-User, Amazonbot).
- Such- und Abruf-Bots bekommen bei „Empfohlen“ bewusst keine eigene Gruppe, damit für sie weiter die Regeln unter `User-agent: *` gelten (z. B. kein Zugriff auf /wp-admin/).
- Vorschau der ausgelieferten robots.txt in der Karte; Hinweis, wenn eine echte robots.txt auf dem Server liegt.
- Die Bot-Liste steckt im Plugin und kommt mit Updates auf alle Websites.

### Prüfung und Standard
- Neue Zeile **„KI-Crawler“** im Dashboard (SEO & Inhalte, nach robots.txt) und neuer Go-Live-Punkt „KI-Crawler-Regeln setzen (KI-Training sperren)“: grün bei aktiven Regeln oder passenden eigenen Regeln (Content-Signal `ai-train=no` bzw. gesperrter GPTBot), sonst gelb.
- **MediaBees-Standard** schaltet jetzt auch das Modul Stammdateien mit den KI-Regeln ein (der eigene robots.txt-Editor bleibt aus).
- Standardmäßig aus.

## [1.65.0] – 2026-11-27

### Neue Prüfung: Datenschutzerklärung vollständig
- Neue Zeile **„Datenschutzerklärung vollständig“** im Dashboard (Recht & Technik, unter „Datenschutzerklärung“). Gelber Hinweis, wenn Statistik oder Barrierefreiheit an sind, ihr Abschnitt in der Datenschutzerklärung aber fehlt – mit dem passenden Shortcode und dem Link „Datenschutzseite bearbeiten“ (bei Elementor-Seiten direkt in Elementor). Fehlen beide Abschnitte, nennt ein Hinweis beide.
- Geprüft werden der normale Seiteninhalt und die Elementor-Daten (Shortcode-Widget, Texteditor). Als vorhanden gilt der Shortcode oder der von Hand eingefügte Text (erkannt an der Überschrift).
- Sind beide Module aus, ist die Zeile grau. Gibt es keine Datenschutzseite, meldet das weiter nur die Zeile „Datenschutzerklärung“.
- Go-Live-Checkliste: Der Punkt „Datenschutzerklärung“ zeigt den Hinweis ebenfalls (setzt keinen Haken von selbst).
- Auch im Zustandsbericht fürs Cockpit enthalten (`site_state`, ID `privacytext`).

## [1.64.1] – 2026-11-27

### Barrierefreiheit: Datenschutz-Abschnitt per Shortcode
- **Neuer Shortcode `[mb_datenschutz_barrierefreiheit]`:** fügt den Abschnitt „Barrierefreiheits-Einstellungen“ in die Datenschutzerklärung ein (Elementor: Shortcode-Widget). Ist das Modul Barrierefreiheit aus, gibt der Shortcode nichts aus.
- Überschrift wie beim Statistik-Shortcode: Standard H3, `ueberschrift="h2"` (h2 bis h6) oder `ueberschrift="keine"`.
- Shortcode und Text lassen sich unter Barrierefreiheit → „Datenschutz“ kopieren.
- Text ergänzt: Das Widget wird vom eigenen Server geladen, externe Dienste sind nicht beteiligt.

## [1.64.0] – 2026-11-27

### Statistik: Datenschutz-Abschnitt per Shortcode
- **Neuer Shortcode `[mb_datenschutz_statistik]`:** fügt den Abschnitt „Reichweitenmessung ohne Cookies“ in die Datenschutzerklärung ein (Elementor: Shortcode-Widget). Der Text kommt immer aktuell aus dem Plugin. Ist das Statistik-Modul aus, gibt der Shortcode nichts aus – keine leere Überschrift, kein Shortcode-Text auf der Seite.
- Überschrift standardmäßig H3, änderbar mit `ueberschrift="h2"` (h2 bis h6) oder `ueberschrift="keine"`.
- Shortcode und Text lassen sich in der Statistik unter „Datenschutz“ kopieren.

### Text überarbeitet
- Ergänzt: Die Statistik läuft auf dem Server des Hosting-Anbieters, ohne externe Analysedienste.
- Ergänzt: Widerspruchsrecht (Art. 21 DSGVO).
- Genauer: „nicht umkehrbarer Prüfwert“ statt „verschlüsselter Wert“; Löschfrist kommt aus dem Plugin.
- Hinweis im Admin vorsichtiger: kein „kein Cookie-Banner nötig“ mehr, sondern Verweis auf den Datenschutzbeauftragten des Kunden.

### Weniger im Browser
- Die Geräteart (Smartphone, Tablet, Desktop) erkennt jetzt der Server an der Browserkennung, die ohnehin mitgeschickt wird. Das Zähl-Skript liest im Browser nur noch die Herkunftsseite. iPads, die sich als Mac ausgeben (iPadOS-Standard), zählen dabei als Desktop.

## [1.63.0] – 2026-11-24

### Neue Prüfungen: Social-Media-Bild und Logo für Google
- **Social-Media-Standardbild:** neuer Punkt im Dashboard („Zustand der Website“) und in der Go-Live-Checkliste. Hinweis, wenn kein Standardbild eingetragen ist, das Bild kleiner als 1200 × 630 px ist, stark vom Querformat abweicht, eine SVG-Datei ist oder die Social-Media-Vorschau ausgeschaltet ist.
- **Logo für Google:** neuer Punkt im Dashboard und in der Go-Live-Checkliste. Geprüft wird das Logo, das Google wirklich bekommt (eigenes Logo, sonst Theme-Logo, sonst Website-Icon). Hinweis, wenn keines da ist, es kleiner als 112 × 112 px ist oder die Firmenangaben für Google nicht eingerichtet sind.
- Die Go-Live-Checkliste hat damit 23 Standardpunkte.

### JPG fürs Teilen
- Ist das Vorschaubild einer Seite ein WebP (z. B. durch die WebP-Umwandlung im Medien-Modul), legt das Plugin automatisch eine JPG-Kopie an und nutzt sie nur für og:image – nicht jede App zeigt WebP-Vorschauen an. Überall sonst bleibt WebP. Die Kopie wird nicht zugeschnitten (höchstens 1200 px breit, transparente Flächen weiß), bei geänderter Bilddatei neu erstellt und mit dem Bild gelöscht.

### Cockpit
- Der Connector liefert im Status jetzt zusätzlich alle Ergebnisse aus „Zustand der Website“ (Feld `site_state`) – neue Prüfungen erscheinen dort automatisch.

## [1.62.4] – 2026-11-24

### Anmeldeseite
- Modernes Login-Design: „Passwort vergessen?“ steht jetzt rechts unter dem Passwortfeld statt neben der Beschriftung. Mit Tab springt man vom Benutzernamen direkt ins Passwortfeld.

### Plugin-Beschreibung
- In der Plugin-Liste und im Fenster „Details anzeigen“ steht jetzt eine einheitliche Beschreibung ohne Modulliste: „Erweiterungen und Werkzeuge von MediaBees für diese Website. Bitte nicht deaktivieren oder löschen.“ Sie muss bei neuen Modulen nicht mehr angepasst werden.

## [1.62.3] – 2026-11-20

### Dashboard-Karte
- Kachel „Besucher“: groß jetzt die Besucher der letzten 7 Tage statt nur von heute (bei wenig besuchten Seiten stand dort oft eine 0), klein darunter die Besucher der letzten 30 Tage und die meistbesuchte Seite.

## [1.62.2] – 2026-11-20

### Updates
- Auf der WordPress-Seite „Aktualisierungen“ erscheint jetzt das MediaBees-Logo statt des grauen Stecker-Symbols.
- „Kompatibilität mit WordPress 7.1.x“ zeigt jetzt „Ja (laut Autor)“ statt „Nicht getestet“: Die Update-Angaben enthalten den Wert „Getestet bis“ aus der readme.txt; Wartungsversionen derselben WordPress-Version gelten wie bei wordpress.org als getestet.
- Hinweis: Beide Angaben kommen von der installierten Version – sichtbar also ab dem nächsten Update nach 1.62.2.

## [1.62.1] – 2026-11-19

### Connector
- Sicherheit: Der Verbindungsschlüssel zum Cockpit wird nur noch im Header `X-MBC-Token` angenommen, nicht mehr als Parameter `?token=` in der Adresse (dort konnte er in Server-Logs landen). Das Cockpit schickt ihn ohnehin nur im Header – an der Verbindung ändert sich nichts. `/ping` liefert weiterhin die Version.

## [1.62.0] – 2026-11-19

### Sicherheit: Header auch bei Cache-Plugins
- **Neu:** Schalter „Header auch über die .htaccess setzen (für Caching-Plugins)“ im Modul Sicherheit (standardmäßig aus). Cache-Plugins wie WP Fastest Cache liefern Seiten ohne PHP aus – dann fehlten die Security-Header. Das Plugin trägt sie jetzt zusätzlich als markierten Block oben in die .htaccess ein, passend zu den eingeschalteten Headern.
- Sicher: Vor jeder Änderung wird der alte Stand gemerkt; antwortet die Website danach mit einem Serverfehler, wird er sofort wiederhergestellt und der Schalter wieder ausgeschaltet. Keine doppelten Header (die Werte aus PHP werden ersetzt).
- Der Block wird bei jeder Änderung der Header aktualisiert und beim Ausschalten, Modul aus, Deaktivieren oder Deinstallieren wieder entfernt. Hat ein anderes Plugin die .htaccess neu geschrieben, ergänzt das Plugin ihn im Backend automatisch wieder.
- Bei nginx, Multisite oder nicht beschreibbarer .htaccess erscheint ein Hinweis; der fertige nginx-Block für den Hoster bleibt wie bisher.
- Erkennt gängige Cache-Plugins (WP Fastest Cache, WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache u. a.) und schlägt den Schalter vor – auch in der Header-Prüfung, im Dashboard und in der Go-Live-Checkliste.

## [1.61.2] – 2026-11-17

### Modul-Leiste
- „Übersicht“ heißt jetzt „Dashboard“ und steht im festen Bereich unten über der Go-Live-Checkliste – immer sichtbar, auch wenn die Modulliste gescrollt wird. Die rote Zahl für Probleme bleibt.
- Die Modulsuche oben in der Leiste ist entfernt.

## [1.61.1] – 2026-11-17

### Optimierungen: modernes Login-Design
- Begrüßung nach Tageszeit und der Satz „Melde dich an, um deine Website zu bearbeiten.“ entfallen – die Anmeldeseite zeigt direkt Logo und Formular. „Passwort vergessen?“ und „Neues Passwort festlegen“ behalten ihre Überschrift.

## [1.61.0] – 2026-11-17

### Optimierungen: modernes Login-Design
- **Neu:** Schalter „Modernes Login-Design“ unter Optimierungen → Anmeldeseite (standardmäßig aus, im MediaBees-Standard an).
- Helle Karte mit Logo der Website (höchstens 72 px hoch), Farbkante oben, weiche Farbflächen und feines Raster im Hintergrund.
- Begrüßung nach Tageszeit („Guten Morgen!“, „Guten Tag!“, „Guten Abend!“) und „Melde dich an, um deine Website zu bearbeiten.“ (in 1.61.1 wieder entfernt); eigene Überschriften für „Passwort vergessen?“ und „Neues Passwort festlegen“.
- Große Felder mit Symbolen, „Passwort vergessen?“ direkt neben „Passwort“, „Angemeldet bleiben“ als Schalter, Knopf über die volle Breite.
- Fehlermeldungen und Hinweise in farbigen Kästen; „Zurück zur Website“ und „Datenschutz“ unter der Karte; Sprachauswahl ausgeblendet.
- **Markenfarbe:** automatisch die Elementor-Primärfarbe (ohne Elementor WordPress-Blau) oder eine eigene Farbe. Die Schrift auf dem Knopf wird automatisch hell oder dunkel – je nachdem, was besser lesbar ist.
- Barrierefrei: Tastaturbedienung, sichtbare Fokusrahmen, ohne JavaScript voll nutzbar, Einblende-Effekt nur ohne „Bewegung reduzieren“. Das Logo erscheint auch, wenn „Website-Identität auf der Anmeldeseite“ aus ist.

## [1.60.0] – 2026-11-13

### Neue „Übersicht“
- **Neu:** Die Seite „Übersicht“ zeigt jetzt den Zustand der Website auf einen Blick. „Willkommen bei MB All-In-One“ und „Aktive Module“ entfallen.
- **Zustand der Website:** Zahl der Probleme (rot), Hinweise (gelb) und Punkte in Ordnung (grün) mit Farbbalken, dazu „Stand“ und „Neu prüfen“.
- **Kacheln:** Fortschritt der Go-Live-Checkliste (bleibt auch, wenn alles erledigt ist), Besucher der letzten 7 Tage mit Vergleich zur Vorwoche, Plugin-Version mit Update-Hinweis.
- **Zu erledigen:** alle roten und gelben Punkte, sortiert nach Wichtigkeit, jeweils mit Link zum passenden Modul.
- **Alles im Blick:** 23 Prüfpunkte in drei Gruppen (SEO & Inhalte, Sicherheit & Schutz, Recht & Technik), u. a. Link-Prüfung, Semantik, Alt-Texte, Medien-Prüfung, Sicherheits-Header, Login-Schutz, Spamschutz, Backup, Updates, Impressum und Datenschutz. Ausgeschaltete Module erscheinen grau mit Link zum Einschalten.
- **Leiste:** rote Zahl bei „Übersicht“, wenn es Probleme gibt (z. B. defekte Links, fehlendes Impressum, kein Backup).

### Go-Live-Checkliste
- **Neu:** Punkt „SEO-Daten für alle Seiten eintragen (Beschreibung, Fokus-Keyword)“ mit automatischer Prüfung. Gezählt werden veröffentlichte Seiten ohne „noindex“, Impressum und Datenschutzerklärung zählen nicht mit.
- SEO-Übersicht: neuer Filter „Ohne Beschreibung oder Fokus-Keyword“.

### Sonstiges
- SEO: Die mittlere Bewertung heißt jetzt „Mittel“ statt „Verbesserungswürdig“ (Seitenliste, SEO-Box).
- Spamschutz: neuer Standard-Sperrsatz „ich wünsche weitere informationen. bitte kontaktieren sie mich per e-mail“. Beim Update wird er auch auf bestehenden Websites ergänzt; eigene Sperrwörter bleiben erhalten.

## [1.59.0] – 2026-11-12

### Neues Modul „Datenbank“
- **Neu:** Modul „Datenbank“ in der Gruppe „Sicherheit & Technik“ (standardmäßig aus, nur MediaBees).
- **Aufräumen** mit Anzahl und ungefährer Größe vorab, einzeln oder „Alles aufräumen“:
  - alte Revisionen – je Seite bleiben die neuesten (Standard 10, einstellbar 0–100) und die automatischen Zwischenspeicherungen; auch Elementor-Revisionen samt ihrer Daten
  - automatische Entwürfe (älter als 7 Tage), Papierkorb (Seiten, Beiträge, Vorlagen)
  - Spam-Kommentare und Kommentare im Papierkorb
  - abgelaufene Zwischenspeicher (Transients)
  - verwaiste Felder von Seiten, Kommentaren und Kategorien, verwaiste Kategorie-Zuordnungen
  - oEmbed-Zwischenspeicher
- **Revisionen begrenzen:** WordPress behält pro Seite nur noch die eingestellte Zahl (hat Vorrang vor WP_POST_REVISIONS in der wp-config.php).
- **Tabellen optimieren** gibt nach dem Aufräumen ungenutzten Platz frei (nur Tabellen von WordPress und MB All-In-One).
- **Übersicht:** Größe der Datenbank, aufräumbare Einträge und Größe der bei jedem Aufruf geladenen Optionen (Warnung ab 800 KB), dazu die größten dieser Optionen und die Tabellen anderer Plugins – nur zur Ansicht, nie gelöscht.
- **Sicher:** Rückfrage bei „Alles aufräumen“ und beim Papierkorb, Hinweis auf das letzte WPvivid-Backup, Tabellen anderer Plugins werden nie angefasst. Große Mengen werden in Etappen aufgeräumt.
- **Optional:** einmal pro Woche nachts automatisch aufräumen (ohne Papierkörbe und Optimieren).

### Sonstiges
- Backup-Hinweis vor endgültigen Löschaktionen als gemeinsamer Baustein (Medien-Prüfung und Datenbank).

## [1.58.0] – 2026-11-12

### Medien: Medien-Prüfung
- **Neu:** Funktion „Medien-Prüfung“ im Modul Medien (standardmäßig aus, nur MediaBees). Sie findet Dateien der Mediathek, die nirgends verwendet werden, damit sie sich gezielt löschen lassen und Speicher frei wird.
- **Durchsucht werden** alle Seiten, Beiträge und Elementor-Vorlagen (Header, Footer, Popups) – auch Entwürfe, geplante und private –, Menüs, Kategorien und Einstellungen. Erkannt werden:
  - Elementor: Bilder, Hintergründe, Galerien, Videos, eigene SVG-Icons, verlinkte Dateien (z. B. PDFs in Buttons), Adressen in HTML- und Text-Widgets
  - Beitragsbilder, Bilder im klassischen und im Block-Editor, Galerie-Shortcodes, Produktgalerien
  - Website-Icon, Theme-Logo, Kopf- und Hintergrundbild, Widgets, SEO-Bild, Back-to-Top-Icon, ACF-Felder, Kategoriebilder
  - alle Größen einer Datei (Vorschaubilder, „-scaled“, bearbeitete Fassungen, angehängtes .webp) und Adressen über ein CDN
- **Drei Stufen:** „Verwendet“ (mit Fundstellen und Link, zum Beispiel direkt in Elementor), „Unsicher“ (nur der Dateiname kommt vor oder die Adresse steht in der Einstellung eines anderen Plugins) und „Nirgends gefunden“. Seiten im Papierkorb und Revisionen zählen nicht.
- **Liste** mit Vorschau, Größe aller Varianten zusammen, Upload-Datum und Fundstellen; Filter nach Art (Bilder, Videos, PDFs …), sortierbar nach Größe oder Datum, Summe oben.
- **Löschen** endgültig samt Vorschaubildern, gezielt per Auswahl. Vorher: Rückfrage, Hinweis auf das letzte WPvivid-Backup und eine erneute Suche je Datei – wurde sie inzwischen eingebaut, wird sie übersprungen. „Verwendete“ Dateien lassen sich nicht löschen.
- Prüfung auf Knopfdruck mit Fortschrittsanzeige oder auf Wunsch einmal pro Woche nachts (löscht nie selbst). Auch große Mediatheken werden in Etappen geprüft.

## [1.57.0] – 2026-11-12

### MediaBees-Karte im Dashboard
- **Neu: Datum und Uhrzeit** über der Begrüßung (Zeitzone der Website).
- **Neu: Zeile „Auf einen Blick“** unter den Kacheln, jede Zahl führt zur passenden Liste:
  - **Seiten** und **Beiträge** mit Entwürfen bzw. geplanten Einträgen. Beiträge entfallen, wenn die Website keine nutzt.
  - **Medien** mit belegtem Speicherplatz des Upload-Ordners (einmal täglich berechnet).
  - **Benutzer** (davon Administratoren) und **Plugins** (verfügbare Updates in Gelb, Link zur Update-Seite) – nur für Administratoren.
- **Neu: Schutz-Zeile** für Administratoren: abgefangene Spam-Nachrichten (Spamschutz) und blockierte Anmeldeversuche (Sicherheit, Login-Schutz) der letzten 7 Tage. Teile ausgeschalteter Module entfallen. Der Spamschutz zählt dafür ab jetzt zusätzlich pro Tag – die Zahl füllt sich also ab dem Update.
- **Kleinigkeiten:** MediaBees-Logo verlinkt auf mediabees.de (neuer Tab), Doppelpunkte hinter „Mo – Do“ und „Fr“, Zeilenumbruch vor „Melde dich gern bei uns.“

## [1.56.0] – 2026-11-12

### Statistik: Daten aus anderen Plugins übernehmen
- **Neu:** Karte „Daten aus anderen Statistik-Plugins“ in der Statistik (nur MediaBees). Sie erkennt die Tabellen von **WP Statistics**, **Burst Statistics** und **Independent Analytics** automatisch, auch wenn das Plugin schon gelöscht ist und nur noch seine Daten in der Datenbank liegen.
- **Vorschau je Plugin:** gefundener Zeitraum, übernehmbarer Zeitraum, Zahl der fehlenden Tage und ungefähre Aufrufe.
- **Übernommen werden:** Aufrufe und Besucher pro Tag, Seiten (mit Besuchern je Seite, soweit vorhanden), Herkunft (Suchmaschinen, soziale Netzwerke, andere Websites, direkt) und Geräte (Smartphone, Tablet, Desktop).
- **Keine Doppelzählung:** nur Tage vor dem Start der eigenen Zählung und nur Tage, für die es noch keine Zahlen gibt. Mehrere Plugins ergänzen sich so gegenseitig, eine Wiederholung ändert nichts.
- **Grenzen:** höchstens 25 Monate zurück (wie die eigene Statistik), Adressen ohne Parameter, keine Admin-Seiten.
- **Große Datenmengen** werden in Etappen übernommen, mit Fortschrittsanzeige. Fortsetzen und Abbrechen sind jederzeit möglich.
- **Hinweis in der Auswertung:** Enthält der gewählte Zeitraum übernommene Zahlen, nennt die Statistik die Quelle und dass die Werte nur ungefähr vergleichbar sind, weil andere Plugins etwas anders zählen.
- Das andere Plugin und seine Daten bleiben unverändert (nur Lesen).
- „Alle Statistikdaten löschen“ entfernt auch die übernommenen Zahlen.

### Sonstiges
- Plugin-Beschreibung nennt jetzt auch das Modul Semantik.

## [1.55.2] – 2026-11-10

### Geändert
- **MediaBees-Karte im Dashboard:** Der Satz „Deine Website wird von MediaBees betreut …“ ist ersetzt durch „Du hast Fragen, Änderungswünsche oder etwas funktioniert nicht? Melde dich gern bei uns.“ Nicht jede Website mit dem Plugin hat einen Wartungsvertrag.

## [1.55.1] – 2026-11-10

### Fehlerbehebung
- **„Optimierungen“ nach dem Update auf 1.55.0 ausgeschaltet:** Ein Seitenaufruf lief während des Updates noch mit dem alten Code (1.54.0) und suchte die entfernte Systemübersicht. Der Absturzschutz hielt das für einen Fehler im Modul und schaltete es ab. Mit 1.55.1 wird ein so ausgeschaltetes Modul automatisch wieder eingeschaltet und der Hinweis verschwindet.
- **Absturzschutz:** Während eines Updates schaltet er keine Module mehr ab. Erkannt wird das am Wartungsmodus von WordPress oder daran, dass die Plugin-Datei fehlt bzw. eine andere Version hat als der laufende Code. Echte Fehler werden wie bisher erkannt.

## [1.55.0] – 2026-11-10

### MediaBees-Karte im Dashboard
- **Neu:** breite, dunkle Karte oben im WordPress-Dashboard mit MediaBees-Logo, persönlicher Begrüßung und „So erreichst du uns“: Telefon 02323 5851085 und info@mediabees.de (beide anklickbar), Bürozeiten Mo – Do 9:00 – 16:00 Uhr, Fr 9:00 – 13:00 Uhr.
- **Vier Kacheln darunter:**
  - **Besucher:** heute, letzte 7 Tage, meistbesuchte Seite, Balken pro Tag, Link „Zur Statistik“.
  - **Link-Prüfung:** „Keine defekten Links“ in Grün oder die Anzahl defekter Links in Rot, Datum der letzten Prüfung, Link zur Link-Prüfung.
  - **Letztes Backup** (WPvivid): Zeitpunkt („Gestern, 03:12 Uhr“) und Zeitplan („automatisch wöchentlich mit WPvivid“). Gelb, wenn kein Zeitplan eingerichtet ist, noch kein Backup existiert oder das letzte Backup älter ist als geplant. Hochgeladene Backups zählen nicht.
  - **System:** WordPress, PHP, Server, Speicher, max. Upload. „Alle Angaben“ klappt die volle Liste auf (Datenbank, Server-IP, Zeitzone …).
- Kacheln zu ausgeschalteten Modulen (Statistik, Link-Prüfung) oder ohne WPvivid entfallen, die übrigen werden breiter.
- **Sichtbarkeit:** Die Karte ist fest (nicht wegklickbar) und für alle sichtbar, die das Dashboard sehen. Die Kacheln sieht, wer Beiträge bearbeiten darf; Abonnenten sehen nur Begrüßung und Kontakt. Links erscheinen nur, wenn die Person die Zielseite öffnen darf. Kunden ohne Plugin-Rechte sehen z. B. den Stand der Link-Prüfung ohne Link dorthin.
- **Einstellung:** Optimierungen → Dashboard → „MediaBees-Karte im Dashboard“. Standardmäßig an (auch nach dem Update auf bestehenden Seiten) und Teil des MediaBees-Standards.
- Sind alle Dashboard-Widgets ausgeblendet, verschwinden auch die leeren gestrichelten Flächen darunter.

### Entfernt
- Die Einzel-Widgets **„Systemübersicht“**, **„Statistik“** und **„Link-Prüfung“** – alles steckt jetzt in der Karte. Der Schalter „Systemübersicht im Dashboard“ entfällt.

## [1.54.0] – 2026-11-10

### Go-Live-Checkliste
- **Kategorien** mit Überschrift, Trennlinie und eigenem Zähler: Rechtliches · SEO & Inhalte · Design & Darstellung · Formulare · MB All-In-One · Technik & Zugänge · Abschluss · Eigene Punkte.
- **Entfernt:** „Kontaktformulare testen mit info@mediabees.de“ und „Verlinkungen: Buttons, Icons, Menüpunkte checken“ (deckt „Alle Links überprüft“ ab).
- **Neu**, jeweils mit automatischem Hinweis: „Statistik aktivieren“ (Modul an?), „Connector aktivieren“ (Modul an und mit dem Cockpit verbunden?), „Sicherheits-Module anpassen (Header aktivieren und prüfen)“ – zeigt, wie viele Sicherheits-Header eingeschaltet sind, und prüft auf der Startseite, ob sie wirklich ankommen.
- **Leiste:** Ist alles erledigt, wird das Symbol der Checkliste grün und der Zähler verschwindet.

### MediaBees-Standard
- Schaltet jetzt zusätzlich ein: Module **Back to Top** und **Smooth Scroll**; Optimierungen „Admin-Menü anpassen“, „Gutenberg deaktivieren“, „CSS des Block-Editors im Frontend nicht laden“, „Admin-Bar aufräumen“, „Fußzeile im Admin-Bereich ausblenden“, „Dashboard-Widgets ausblenden“; Medien „Ordner als ZIP herunterladen“, „Unendliches Scrollen“, „Datei ersetzen“, „SVG-Upload“; Back to Top „Auf Tablets ausblenden“ und „Auf Smartphones ausblenden“. Connector und SMTP bleiben außen vor.

### Neue Standardwerte im Plugin
Gelten auf Seiten, auf denen die jeweilige Einstellung noch nie gespeichert wurde – eigene Einstellungen bleiben unverändert.
- **Admin-Menü:** Dashboard │ Seiten · Beiträge · Medien │ Elementor · Plugins · Design │ Benutzer · Einstellungen · Werkzeuge │ WPvivid Backup – alle übrigen Plugins danach. „Hello“ und „Templates“ ausgeblendet und ganz unten (sichtbar mit „Alles anzeigen“). „Menü reduzieren“ ausgeblendet. „Auf Standard zurücksetzen“ im Menü-Editor stellt genau diese Reihenfolge her. Ausgeblendete Menüpunkte stehen jetzt generell am Ende.
- **Dashboard-Widgets:** ausgeblendet sind Willkommen, Auf einen Blick, Aktivität, Schneller Entwurf, WordPress-Veranstaltungen und -Neuigkeiten, Website-Zustand und die Elementor-Übersicht. Die eigenen Widgets (Systemübersicht, Link-Prüfung, Statistik) bleiben.
- **Smooth Scroll:** lerp 0,2 (vorher 0,1).
- **Medien:** SVG-Upload standardmäßig nur für Administratoren (vorher auch Redakteure).

## [1.53.0] – 2026-11-10

### Neu
- **Modul „Semantik“** unter „SEO & Inhalte“ (standardmäßig aus). Ruft jede veröffentlichte Seite wie ein Besucher auf und prüft die Überschriften im fertigen HTML – inklusive Header, Footer und dem Seitentitel des Themes. Popups und versteckte Bereiche zählen nicht mit.
  - **Fehler:** keine H1, mehr als eine H1 (mit Herkunft, z. B. „Theme-Seitentitel“ + „Inhalt“, und Tipp zum Ausblenden des Titels in Elementor), nur die H1 aus dem Header (z. B. Logo), leere Überschriften.
  - **Hinweise:** übersprungene Ebene (z. B. H2 → H4), H1 nicht am Anfang des Inhalts, gleiche H1 auf mehreren Seiten, sehr lange Überschriften, Haupt-Keyword aus dem SEO-Modul fehlt in der H1, zwei H1 je für Desktop bzw. Mobil.
  - **Header & Footer:** Überschriften, die auf (fast) allen Seiten vorkommen, werden einmal gesammelt bewertet statt auf jeder Seite – mit Link zur Elementor-Vorlage.
  - **Gliederung pro Seite:** eingerückt wie ein Inhaltsverzeichnis, Problemstellen rot bzw. gelb markiert, mit „Mit Elementor bearbeiten“ und „Ansehen“.
  - Jeder Fund lässt sich ausblenden. „Jetzt prüfen“ mit Fortschritt, optional wöchentlich automatisch (nachts). Seiten immer, Beiträge per Schalter.
  - **Leiste:** rote Zahl = Seiten mit Fehlern (ein Fehler in Header/Footer zählt einmal).
  - **SEO-Kasten:** Beim Bearbeiten einer Seite steht unter der Google-Vorschau eine Zeile mit dem Stand der letzten Prüfung, z. B. „1 × H1 ✓ · Ebenen in Ordnung“, mit Link zur Gliederung.
- **Go-Live-Checkliste:** „Semantik überprüfen (H1, H2, H3)“ zeigt jetzt das Ergebnis des Moduls.

### Geändert
- Link-Prüfung: Styles für Status und Fortschritt liegen in einer gemeinsamen Methode (vom Modul „Semantik“ mitgenutzt).

## [1.52.0] – 2026-11-10

### Neu
- **Link-Prüfung: Telefon und E-Mail.** Bisher wurden `tel:`- und `mailto:`-Links übersprungen. Jetzt wird ihr Format geprüft (nicht, ob es Nummer oder Postfach gibt – dafür bräuchte es einen externen Dienst):
  - **Fehler** (unter „Defekte Links“): Link ohne Nummer/Adresse, Buchstaben oder ungültige Zeichen in der Nummer, „(0)“ in der Nummer (wählt international falsch, mit Korrekturvorschlag), zu kurz/zu lang, ungültige E-Mail-Adresse (z. B. Komma statt Punkt, Leerzeichen), `mailto:` doppelt, Adresse oder Nummer ohne `mailto:`/`tel:` verlinkt.
  - **Hinweise:** Leer- oder Trennzeichen in der Nummer, Nummer ohne Ländervorwahl (jeweils mit sauberer Schreibweise als Vorschlag), sichtbarer Text zeigt eine andere Nummer/Adresse als der Link (z. B. Button „0201 12345“ ruft eine andere Nummer an).
  - **Unverlinkt:** Telefonnummern und E-Mail-Adressen, die im Text stehen, aber nicht verlinkt sind (Hinweis). Datum, Uhrzeiten, Preise, Postleitzahlen, IBAN und Faxnummern werden dabei nicht gemeldet. Bei Elementor zählen Texte von verlinkten Buttons, Überschriften und Listenpunkten als verlinkt.
  - Gilt für Seiten, Beiträge, Elementor-Inhalte und -Vorlagen sowie Menüpunkte. Jeder Treffer lässt sich wie gewohnt ausblenden (z. B. eine Bestellnummer, die wie eine Telefonnummer aussieht).

### Geändert
- **Go-Live-Checkliste:** Punkt „E-Mail-Adressen und Telefonnummer checken und verlinken“ heißt jetzt **„Alle Links überprüft“** und zeigt das Ergebnis der Link-Prüfung (Fehler, Hinweise, davon Telefon/E-Mail) mit Link dorthin. Ein bereits gesetzter Haken bleibt erhalten.

## [1.51.0] – 2026-11-10

### Neu
- **Go-Live-Checkliste:** Neuer Eintrag in der Modul-Leiste direkt über „Einstellungen“, mit Fortschritt („3/19“, grüner Haken, wenn alles erledigt ist). Nur für das Konto „mediabees“ sichtbar (wie die Einstellungen).
  - 19 Standardpunkte aus der MediaBees-Übergabe-Checkliste; „Yoast: LLMS.txt“ heißt jetzt „llms.txt im SEO-Modul aktivieren“, beim Kontaktformular steht „Spamschutz aktivieren“ statt Honeypot/WP Armour.
  - Häkchen gelten pro Website und werden sofort gespeichert. Eigene Punkte lassen sich hinzufügen und löschen. Standardpunkte lassen sich nur ausblenden („auf dieser Seite nicht nötig“) und wieder einblenden – so erscheinen neue Standardpunkte aus späteren Updates auch auf bestehenden Listen.
  - „Häkchen zurücksetzen“ und „Standardliste wiederherstellen“ mit Rückfrage.
  - **Automatische Hinweise** bei 13 Punkten (grün „sieht gut aus“, gelb „bitte prüfen“, mit Link zur passenden Stelle) – den Haken setzt man trotzdem selbst: Suchmaschinen-Sichtbarkeit und noindex der Startseite, Impressum, Datenschutzseite, Google Fonts lokal (Elementor), `::selection` im CSS, Spamschutz, WPvivid-Zeitplan, robots.txt (sperrt nichts, Sitemap eingetragen), defekte Links, überflüssige Themes, Elementor-Pro-Lizenz, Bilder ohne Alt-Text, llms.txt.
  - Funktioniert auch ohne JavaScript.

## [1.50.0] – 2026-11-06

Sicherheits-Update nach der Prüfung vom 06.11.2026. Keine der Lücken war ohne Weiteres für einen Angriff auf die Website nutzbar; sie sind trotzdem alle geschlossen.

### Sicherheit
- **Benutzernamen verbergen:** Die REST-Adresse `/wp/v2/USERS/1` (mit Großbuchstaben) lieferte den Benutzernamen trotzdem aus, weil WordPress REST-Adressen ohne Rücksicht auf Groß- und Kleinschreibung auflöst. Jetzt sind alle Schreibweisen gesperrt, auch über `_embed`.
- **Agentur-Sperre:** Andere Administratoren können MB All-In-One nicht mehr über Umwege deaktivieren oder ändern:
  - Deaktivieren ist zentral über das WordPress-Recht gesperrt – greift in der Plugin-Liste, per AJAX und per REST, auch mit Großbuchstaben in der Adresse. Damit ist auch Löschen ausgeschlossen.
  - Über `options.php` („Alle Einstellungen“) lassen sich keine Optionen von MB All-In-One, des Connectors und der Plugin-Liste mehr ändern.
  - Eine hochgeladene Plugin-ZIP kann das Plugin nicht mehr ersetzen. Updates aus dem MediaBees-Repository bleiben möglich.
- **IP-Erkennung hinter Proxys:** Zuerst zählt die von den Proxys angehängte Adresse in `X-Forwarded-For`; `X-Real-IP` nur noch, wenn es keine `X-Forwarded-For` gibt. Damit lässt sich die Anmelde-Sperre nicht mehr mit einer selbst gesetzten `X-Real-IP` umgehen.
- **Medienordner:** Verschieben in Ordner und Ordner-Download nur noch für Dateien, die man bearbeiten darf (Autoren: eigene; Redakteure und Admins: alle).
- **Updates:** Eine Update-ZIP wird nur noch installiert, wenn GitHub eine Prüfsumme liefert und sie passt.

### Verbessert
- **Statistik:** Höchstens 100 verschiedene andere Websites als Herkunft pro Tag, alle weiteren zählen als „Weitere Websites“ (gefälschte Herkunftsangaben lassen die Tabelle nicht mehr wachsen).
- **Link-Prüfung:** Ruft die eigene Website nur noch ohne Port, über 80/443 oder den Port der Website ab.
- **Spamschutz:** Der unsichtbare Nachweis gilt 6 statt 48 Stunden und wird bei lange offenen Seiten beim Klick ins Formular erneuert.
- **llms-full.txt:** Wird nach Änderungen im Hintergrund neu erzeugt. Während des Aufbaus bekommen Besucher die letzte Fassung – viele gleichzeitige Aufrufe lösen keine Neuberechnungen mehr aus.
- **llms.txt:** Eine manipulierte Adresse wie `?mbaio_llms[]=…` erzeugt keine PHP-Warnung mehr.
- **Modul-Schutz:** Zeit- und Speicherlimit-Fehler schalten kein Modul mehr ab. „Sicherheit“ und „Spamschutz“ werden nur noch bei einem Fehler beim Start abgeschaltet.

## [1.49.1] – 2026-11-06

### Behoben
- **Auswahllisten** auf allen Plugin-Seiten: Beim Überfahren mit der Maus und im Fokus wurde die Schrift dunkel (WordPress setzt dann `#1e1e1e`) und war auf dem dunklen Hintergrund kaum lesbar (Kontrast 1,1 : 1). Jetzt bleibt sie hell; Firefox zeigt im Fokus keine durchsichtige Schrift mehr, und deaktivierte Listen bleiben dunkel statt hellgrau.

## [1.49.0] – 2026-11-06

### Entfernt
- **Anleitung:** Die eingebaute Anleitung ist komplett raus – Seite, Menüpunkt „Anleitung“ in der Modul-Leiste, die Knöpfe „Anleitung“ auf den Modulseiten, alle Texte (`docs/`, `ANLEITUNG.md` der Module) und das Prüfskript `dev/check-anleitung.js`. Sie wird nicht mehr gepflegt; der Schritt ist aus der Release-Checkliste gestrichen.
- **Modul Firmendaten** samt Elementor-Tags („MB Firmendaten“) und Shortcodes `[mb_firma]`, `[mb_firma_link]`, `[mb_oeffnungszeiten]`. Die Firmenangaben für Google pflegst du wieder im Modul SEO unter „Strukturierte Daten → Unternehmen“; die Felder dort sind wieder sichtbar.

### Geändert
- **Update von 1.44–1.48:** War Firmendaten eingeschaltet, übernimmt das Update Name, Logo, Telefon, E-Mail, Adresse und Öffnungszeiten in die SEO-Firmenangaben und führt die Social-Media-Profile mit den vorhandenen Profilen zusammen (höchstens 10). Mobil, Fax, WhatsApp, Zusatz und eigene Felder entfallen. Danach werden die gespeicherten Firmendaten gelöscht.
- **MediaBees-Standard:** Firmendaten ist nicht mehr in der Liste.

## [1.48.0] – 2026-11-05

### Neu
- **Einstellungen → MediaBees-Standard:** Der Knopf „MediaBees-Standard anwenden“ schaltet die Grundausstattung für Kundenseiten ein. Module: SEO, Firmendaten, Weiterleitungen, Link-Prüfung, Sicherheit, Spamschutz, Aktivitätsprotokoll, Medien, Optimierungen. Funktionen: Benutzernamen verbergen, Systemübersicht, Spalte „Letzte Anmeldung“, Menüs duplizieren, Kameradaten entfernen, WebP, große Bilder verkleinern. Die Liste zeigt vorher, was schon an ist und was eingeschaltet wird. Es wird nur eingeschaltet, nie ausgeschaltet; alle anderen Einstellungen bleiben unverändert. Connector und SMTP gehören nicht dazu; gesperrte oder nach einem Fehler ausgeschaltete Module bleiben aus.
- **Back to Top → Eigenes Icon:** Bild aus der Mediathek (am besten SVG) als Icon. Standard: einfarbig in der Icon-Farbe (per CSS-Maske, wirkt bei jedem SVG); mit „Originalfarben des SVG behalten“ bleibt das Bild bunt. Das Bild wird als Datei geladen, nicht in die Seite eingebettet. Live-Vorschau beim Auswählen.
- **Elementor-Primärfarbe automatisch:** Bei Back to Top (Icon, Fortschritt) und Barrierefreiheit (Hintergrund) ist „Automatisch: Elementor Primär“ Standard – auf der Website steht `var(--e-global-color-primary, …)`, die Farbe folgt also den globalen Farben von Elementor. Haken raus = eigene Farbe. Ohne Elementor gelten die bisherigen Farben.
- **Barrierefreiheit:** Die Symbolfarbe ist standardmäßig automatisch – Weiß oder fast Schwarz, je nachdem, was auf dem Hintergrund besser lesbar ist (auch live in der Vorschau).

### Geändert
- Bestehende Seiten: Wer noch die alten Standardfarben hatte (Back to Top `#111111`, Barrierefreiheit `#1d4ed8` / `#ffffff`), bekommt beim Update automatisch die Elementor-Primärfarbe. Selbst eingestellte Farben bleiben.
- Farbfelder können eine Option „Automatisch“ haben (neue Kernklasse `Elementor_Colors`).

## [1.47.0] – 2026-11-03

### Neu
- **Medien → Ordner → „Ordner als ZIP herunterladen“** (Standard: aus): Im Menü „…“ jedes Ordners lädt „Als ZIP herunterladen“ alle Dateien des Ordners samt Unterordnern (als Ordner im ZIP) herunter – als Originale, d. h. bei von WordPress verkleinerten Fotos („-scaled“) die hochgeladene Fassung, ohne Vorschaubilder. Höchstens 1.000 Dateien bzw. 1 GB pro ZIP (Filter `mbaio_mf_download_max_bytes`). Erlaubt für alle, die Dateien hochladen dürfen; es kommen nur Dateien aus dem Upload-Ordner ins ZIP. Das ZIP wird nur kurz zwischengespeichert und nach dem Download gelöscht.

## [1.46.0] – 2026-11-03

### Neu
- **Optimierungen → Inhalte → „Menüs duplizieren“** (Standard: aus): Knopf „Menü duplizieren“ unter Design → Menüs. Die Kopie „Name (Kopie)“ enthält alle Einträge mit Reihenfolge, Unterpunkten, CSS-Klassen, Link-Zielen, Beschreibungen und Zusatzangaben anderer Plugins (z. B. Icons), ist aber keinem Menü-Bereich zugeordnet. Kopien bleiben normale Menüs, auch wenn die Funktion ausgeschaltet wird.

## [1.45.0] – 2026-11-03

### Neu
- **Medien → Rasteransicht:** „Unendliches Scrollen“ – die Mediathek lädt beim Herunterscrollen weiter statt „Mehr laden“ zu zeigen.
- **Optimierungen → Dashboard:** „Dashboard-Widgets ausblenden“ für alle Benutzer, inklusive „Willkommen“-Feld. Die Liste füllt sich beim Aufruf des Dashboards und wächst mit neuen Widgets. Die Auswahl wird beim Export / Import übertragen.
- **Optimierungen → Dashboard:** „Systemübersicht im Dashboard“ – eigenes Widget mit Webserver, PHP, Datenbank, Server-IP, WordPress-Version, Speicherlimit, Upload-Größe und Zeitzone; nur für Benutzer mit Plugin-Rechten (bei Agentur-Sperre nur MediaBees).
- **Optimierungen → Admin-Bereich:** Spalte „Letzte Anmeldung“ in der Benutzerliste, sortierbar; übernimmt einmalig die letzten Anmeldungen aus dem Aktivitätsprotokoll.
- **Sicherheit → Spuren verwischen:** „Benutzernamen verbergen“ – Autorenarchive und `?author=` liefern 404 ohne Weiterleitung, Autoren-Links zeigen auf die Startseite, `/wp-json/wp/v2/users` ist für nicht angemeldete Besucher gesperrt, keine Benutzer-Sitemap, oEmbed nennt die Website statt des Autors.

Alle neuen Funktionen sind standardmäßig aus.

## [1.44.1] – 2026-11-03

### Behoben
- **Spamschutz:** Der Ersatzwert „Nachweis nicht geladen“ ließ sich von Bots fälschen und umging Browser-Nachweis und Mindestzeit. Jetzt versucht das Skript dreimal, den Nachweis zu holen (und noch einmal beim Klick ins Formular). Klappt es nicht, sieht der Besucher die Bitte, die Seite neu zu laden; die Nachricht steht mit dem Grund „Nachweis nicht geladen“ im Spam-Protokoll und lässt sich zustellen.
- **Connector:** Verfügbare Plugin-Updates werden jetzt mit Plugin-Namen und installierter Version ans Cockpit gemeldet (vorher „?“ und Dateipfad). Die Diagnose zeigt `WP_DEBUG` nur noch einmal (unter „Sicherheit“) statt zusätzlich als „Debug-Modus“, der mit der gleichnamigen Connector-Einstellung verwechselt werden konnte.
- **Statistik:** Das Zähl-Skript ist von „JavaScript verzögern“ in WP Rocket und von LiteSpeed, Autoptimize und Cloudflare Rocket Loader ausgenommen – Besucher ohne Klick oder Scrollen werden wieder gezählt. Die Signatur nutzt einen eigenen Schlüssel statt der WordPress-Salts; neue Salts schließen Seiten aus dem Cache nicht mehr vom Zählen aus (alte Signaturen gelten weiter).
- **Link-Prüfung:** Wird das Modul während einer Prüfung ausgeschaltet, wird die Prüfung abgebrochen – vorher stand bis zu zwei Stunden „Prüfung läuft …“. Die Dashboard-Kachel verspricht keine nächtliche Prüfung mehr, wenn die automatische Prüfung aus ist.
- **SEO-Übersicht:** Nach einer Änderung wird der Cache der Seite jetzt auch in WP Rocket, W3 Total Cache, WP Super Cache, SiteGround und WP Fastest Cache geleert (vorher nur LiteSpeed).
- **Aktivitätsprotokoll:** Auch das erste Speichern einer Einstellung wird erfasst (vorher nur spätere Änderungen), ebenso Firmendaten und Agentur-Sperre.
- **Stammdateien:** Die Rückfrage bei „In das Feld übernehmen“ hat einen eigenen, passenden Text.
- **Medien:** Die Rückfrage vor der Ordner-Übernahme kommt aus dem Kern statt aus einer Datei des Connectors.
- **SMTP:** doppelter Code-Kommentar entfernt; ein älterer Changelog-Eintrag zum Envelope-Absender präzisiert (gilt beim Versand über SMTP).

## [1.44.0] – 2026-11-03

### Neu
- **Modul Firmendaten** (SEO & Inhalte, Standard: aus, nur für MediaBees): Firmenname, Zusatz/Slogan, Logo, Adresse, E-Mail, Telefon, Mobil, Fax, WhatsApp, Öffnungszeiten (zwei Zeiträume pro Tag, auch über Mitternacht), zehn Social-Media-Profile und bis zu 20 eigene Felder (Text, Telefonnummer, E-Mail, Link) an einer Stelle.
- **Elementor-Tags** in der Gruppe „MB Firmendaten“: „Firmendaten“ (Text, optional als Link), „Firmendaten-Link“ (für Buttons, Icons, Bilder), „Öffnungszeiten“ (Tabelle, kompakt, heute, jetzt geöffnet/geschlossen) und „Firmenlogo“. Auch in den neuen Widgets von Elementor 4 nutzbar.
- **Shortcodes** `[mb_firma feld="…"]` (mit `link="ja"` und `text="…"`), `[mb_firma_link feld="…"]` und `[mb_oeffnungszeiten format="…"]` – auch für Formular-E-Mails, Borlabs Cookie und Widgets.
- Links entstehen automatisch: `tel:` in internationaler Form (Vorwahl aus dem Land), `mailto:` (E-Mail verschlüsselt ausgegeben), WhatsApp (`wa.me`), Google Maps mit Firma und Adresse.
- „Heute“ und „Jetzt geöffnet“ rechnet ein kleines Skript im Browser mit der Zeitzone der Website nach – richtig trotz Seiten-Cache.
- Karte „So setzt du die Daten ein“ zeigt alle Felder mit Shortcode, Ausgabe und Link.
- Firmendaten werden beim Export / Import nicht übertragen.

### Geändert
- **SEO:** Ist Firmendaten an, kommen Name, Logo, Telefon, E-Mail, Adresse, Öffnungszeiten und Social-Media-Profile der strukturierten Daten von dort; die Felder im SEO-Modul sind dann ausgeblendet (ihre Werte bleiben gespeichert). Beim ersten Einschalten übernimmt Firmendaten die vorhandenen SEO-Firmenangaben.

## [1.43.0] – 2026-11-03

### Neu
- **Agentur-Sperre** (Einstellungen → Agentur-Sperre, Standard: an): Gibt es auf der Website ein Administratorkonto mit dem Benutzernamen „mediabees“, sieht und ändert nur dieses Konto das Plugin. Andere Administratoren – meist die Kunden – sehen die Plugin-Seiten und die Anleitung nicht mehr, können MB All-In-One nicht deaktivieren oder löschen (Plugin-Liste, Sammelaktionen, REST-API), die Plugin-Dateien nicht im Datei-Editor ändern und das Konto „mediabees“ nicht bearbeiten, herabstufen oder löschen.
- Funktionen für Redakteure bleiben für Kunden nutzbar: SEO-Box im Editor, Lauftext-Text, Medienordner, Statistik, Seiten duplizieren. Plugin-Updates können weiter alle Administratoren einspielen.
- Ohne Konto „mediabees“ wartet die Sperre, alle Administratoren sehen das Plugin wie bisher. Die Sperre wird beim Export / Import nicht übertragen.
- Notschlüssel in der `wp-config.php`: `define( 'MBAIO_AGENCY_LOCK', false );` hebt die Sperre auf, `define( 'MBAIO_AGENCY_USERS', 'mediabees,pascal' );` schaltet andere Benutzernamen frei.

### Geändert
- Alle Plugin-Seiten und -Aktionen prüfen die eigene Berechtigung `mbaio_manage` statt direkt `manage_options`. Auch Link-Prüfung, das Löschen der Statistikdaten, die Lauftext-Platzierung und Code Snippets hängen jetzt daran.

## [1.42.0] – 2026-11-03

### Geändert
- **Spamschutz – Sperrwörter:** Satzzeichen spielen beim Vergleich keine Rolle mehr. „Hallo, wir bieten SEO!“ in einer Nachricht trifft den Eintrag „hallo wir bieten seo“ und umgekehrt; Leerzeichen, Zeilenumbrüche, Bindestriche und Satzzeichen zwischen den Wörtern zählen alle gleich. Damit lassen sich ganze Sätze sinnvoll sperren.
- **Spamschutz – Sperrwörter:** Unsichtbare Zeichen (z. B. Nullbreite-Leerzeichen oder weiches Trennzeichen mitten im Wort) werden vor dem Vergleich entfernt, damit z. B. „viagra“ mit einem versteckten Zeichen in der Mitte nicht mehr durchrutscht.
- Einträge ganz ohne Buchstaben und Ziffern (z. B. „€€€“) werden weiter wörtlich gesucht. Bestehende Listen müssen nicht angepasst werden.

## [1.41.3] – 2026-10-30

### Geändert
- **Plugin-Liste:** Der Link unter „MB All-In-One“ heißt jetzt „Einstellungen“ statt „Module“ und führt wie bisher zur Übersicht des Plugins.

### Intern
- Test-Version für die Korrektur aus 1.41.2: Nach diesem Update darf die Plugin-Liste die neue Version nicht mehr kurz als „verfügbar“ anzeigen.

## [1.41.2] – 2026-10-30

### Behoben
- **Updates:** Direkt nach einem Update meldete die Plugin-Liste die gerade installierte Version kurz weiter als „verfügbar“, bis die Seite neu geladen wurde. Die Update-Prüfung liest die installierte Version jetzt aus der Plugin-Datei statt aus dem noch geladenen alten Code. Hinweis: Beim Update auf diese Version selbst läuft noch der alte Code, der Hinweis kann also ein letztes Mal kurz erscheinen.

## [1.41.1] – 2026-10-30

### Behoben
- **SEO:** Die empfohlene Länge der Meta-Description heißt jetzt überall 120 bis 160 Zeichen. Bisher nannten SEO-Box und Analyse 156 Zeichen, gerechnet wurde aber schon mit 160.
- **SEO:** Der Hinweis bei einem zweiten aktiven SEO-Plugin beginnt mit „MB All-In-One – SEO:“ statt mit dem alten Namen „MediaBees SEO:“.

### Intern
- Erste Version, die über die neue Update-Funktion aus GitHub verteilt wird.

## [1.41.0] – 2026-10-30

### Neu
- **Updates über GitHub:** Das Plugin holt neue Versionen aus dem öffentlichen Repository `MediaBees-Webdesign/MediaBees-All-In-One`. Die Website fragt alle 12 Stunden nach; eine neue Version erscheint wie jedes andere Plugin-Update unter „Plugins“ und „Dashboard → Aktualisierungen“, auch automatische Updates sind möglich. Diese Version muss einmalig per ZIP installiert werden, danach kommen Updates von selbst.
- **„Nach Updates suchen“** in der Plugin-Liste neben „Von MediaBees“: fragt sofort bei GitHub nach und meldet das Ergebnis. „Details ansehen“ zeigt die Patchnotes der neuen Version, „Plugin-Webseite aufrufen“ bleibt erhalten.
- **Einstellungen → Updates:** installierte und neueste Version, Zeitpunkt der letzten Prüfung, Knopf „Nach Updates suchen“ und Link zu allen Versionen auf GitHub.

### Sicherheit
- Installiert wird nur eine ZIP aus genau diesem Repository. Sie muss zur SHA-256-Prüfsumme von GitHub passen und den Ordner `mediabees-all-in-one` enthalten – sonst bricht das Update ab und die installierte Version bleibt unverändert.
- Der Eintrag „Update URI“ im Plugin-Kopf verhindert, dass WordPress ein gleichnamiges Plugin von wordpress.org einspielt.

## [1.40.1] – 2026-10-30

### Behoben
- **Spamschutz → Sendebremse:** Zählt jetzt nach der echten IP des Besuchers, auch hinter Cloudflare oder einem Proxy (wie der Login-Schutz). Bisher teilten sich dort viele Besucher einen Zähler, und echte Anfragen konnten blockiert werden.
- **Aktivitätsprotokoll → Fehlanmeldungen:** Gespeichert wird nur noch der Name eines bestehenden Kontos (eine eingegebene E-Mail-Adresse wird zum Benutzernamen). Alles andere erscheint als „Unbekannter Benutzername“, damit ein versehentlich ins Benutzerfeld getipptes Passwort nie im Protokoll landet. Vorhandene Einträge werden beim Update automatisch bereinigt.
- **Code Snippets → Export / Import:** Die Snippets sind jetzt im Export der Plugin-Einstellungen enthalten. Beim Import ersetzen sie die vorhandenen Snippets und kommen ausgeschaltet und ohne Seitenauswahl an. Importieren kann nur, wer Snippets bearbeiten darf; ältere Exportdateien ohne Snippets lassen die vorhandenen unverändert.
- **Code Snippets:** Neue Snippets sind zunächst ausgeschaltet.

## [1.40.0] – 2026-10-30

### Neu
- **Anleitung:** Eine eingebaute Anleitung für das Team erklärt alle Funktionen des Plugins kurz: eine Einführung (Installieren und aktualisieren, Modul-Leiste, Export/Import, Sicherheitsnetz und Notschalter, Deinstallieren) und für jedes Modul Überblick, Einstellungen, weitere Funktionen, Praxistipps und was beim Ausschalten passiert. Zu finden unten in der Modul-Leiste unter „Anleitung“; nur für Administratoren.
- **Suche in der Anleitung:** Findet jedes Wort in allen Abschnitten, blendet den Rest aus und hebt die Treffer hervor. Enter springt zum ersten Treffer, Escape leert die Suche. Links ein Inhaltsverzeichnis mit allen Modulen und ihrem Status.
- **Knopf „Anleitung“** oben auf jeder Modulseite springt direkt zum passenden Abschnitt.
- **Neu-Markierungen:** Funktionen aus den letzten beiden Versionen sind in der Anleitung als „Neu in …“ gekennzeichnet.

### Intern
- Jedes Modul hat seine Anleitung als `ANLEITUNG.md` im eigenen Ordner, die Einführung liegt in `docs/einfuehrung.md`. Die Pflege gehört ab jetzt zur Release-Checkliste.
- Neue Prüfung `dev/check-anleitung.js`: meldet fehlende Anleitungen und Abschnitte sowie Kartenüberschriften und Feldbeschriftungen der Modulseiten, die in der Anleitung nicht vorkommen.

## [1.39.0] – 2026-10-30

### Neu
- **Sicherheitsnetz für die Module:** Stürzt ein Modul ab – beim Start oder später in einer seiner Funktionen –, wird nur dieses Modul automatisch ausgeschaltet. Alle anderen Module laufen weiter. Im Backend erscheint ein roter Hinweis mit Modulname und Fehlermeldung sowie „Wieder einschalten“ und „Hinweis ausblenden“; die Modul-Leiste zeigt einen Warnpunkt. Ist der Connector aktiv, meldet er Abstürze ans Cockpit (Heartbeat und Zustandsbericht). Bei einem Absturz außerhalb des Startvorgangs zeigt nur der eine betroffene Aufruf die Fehlerseite, danach läuft die Website ohne das Modul.
- **Notschalter in der wp-config.php:** `define( 'MBAIO_DISABLE_MODULES', 'seo,redirects' );` schaltet einzelne Module ab, auch wenn das Backend nicht erreichbar ist. Der gespeicherte Zustand bleibt erhalten; nach dem Entfernen des Eintrags sind die Module wieder an. Solange der Eintrag gesetzt ist, zeigt das Backend einen Hinweis, und der Schalter in der Modul-Leiste ist gesperrt.
- **SEO → Wechsel zu einem anderen SEO-Plugin:** „Für Yoast SEO vorbereiten“ bzw. „Für Rank Math vorbereiten“ überträgt SEO-Titel, Beschreibungen, Fokus-Keywords, Canonical, noindex/nofollow und Social-Media-Angaben aller Seiten und Beiträge in die Felder des anderen Plugins. Vorhandene Angaben dort bleiben unverändert, die eigenen bleiben erhalten. Hinweis auf den CSV-Export der Weiterleitungen.
- **Neues Modul „Aktivitätsprotokoll“** (Standard: aus): Anmeldungen (erfolgreich, fehlgeschlagen, Abmelden), Inhalte (Seiten, Beiträge, Elementor-Vorlagen: erstellt, bearbeitet, veröffentlicht, zurückgezogen, Papierkorb, wiederhergestellt, gelöscht), Medien (hochgeladen, gelöscht), Plugins und Themes (aktiviert, deaktiviert, installiert, aktualisiert, gelöscht), WordPress-Updates, Benutzer (angelegt, gelöscht, Rolle geändert) sowie WordPress-Einstellungen und Module/Einstellungen dieses Plugins. Mehrfaches Speichern derselben Seite und wiederholte Fehlanmeldungen innerhalb von zehn Minuten werden zu einem Eintrag zusammengefasst. Filter nach Benutzer, Bereich, Zeitraum und Suchbegriff, CSV-Export, Aufbewahrung 30/90/180/365 Tage (Standard 90), IP-Adressen gekürzt (voll auf Wunsch). Nur für Administratoren.

## [1.38.0] – 2026-10-30

### Neu
- **Optimierungen → „jQuery Migrate nicht laden“** (Standard: aus): Lässt im Frontend die Übergangshilfe für sehr alten jQuery-Code weg (rund 13 KB weniger, die den Seitenaufbau aufhalten). Entfernt wird Migrate nur als Abhängigkeit von jQuery – fordert ein Plugin es ausdrücklich an, bleibt es geladen. Backend, Anmeldeseite, Elementor-Editor (Vorschau) und Customizer bleiben unberührt. Notausgang für einzelne Websites per Filter `mbaio_remove_jquery_migrate` (`__return_false`). Die Beschreibung am Schalter erklärt, wie man eine Seite vorher prüft (SCRIPT_DEBUG, Konsole auf „JQMIGRATE“-Warnungen).

### Geändert
- **Optimierungen:** Neue Karte „Ladezeit im Frontend“. Der Schalter „WordPress-Emojis deaktivieren“ ist von „Deaktivieren“ dorthin umgezogen (Einstellung unverändert).

## [1.37.0] – 2026-10-29

### Geändert
- **SEO-Analyse → „Keyword in der URL“:**
  - Fehlt das Keyword in der Adresse, ist das nur noch ein **Hinweis** (hohler blauer Kreis) – nie mehr „Problem“ und ohne Einfluss auf die Gesamtbewertung. Die Adresse ist für Google nur ein kleiner Faktor.
  - **Startseite ausgenommen:** Ihre Adresse ist immer „/“, die Prüfung entfällt dort.
  - **Lockerer Vergleich:** Es reicht, wenn wichtige Wörter des Keywords in der Titelform stehen (z. B. „webdesign“ bei „Webdesign Agentur Herne“). Umlaute gelten gleich (ü = ue = u, ß = ss), Füllwörter wie „für“ oder „und“ zählen nicht, Einzahl/Mehrzahl und zusammengesetzte Wörter werden erkannt (Leistung/Leistungen, „webdesignagentur“).
  - **Je nach Stand der Seite:** Bei veröffentlichten Seiten weist der Hinweis darauf hin, dass eine geänderte Titelform eine Weiterleitung von der alten Adresse braucht (Modul „Weiterleitungen“). Bei noch nicht veröffentlichten Seiten gibt es einen Vorschlag für die Titelform.
  - Nach dem Update werden die Bewertungen aller Seiten und Beiträge mit Fokus-Keyword im Hintergrund neu berechnet (in kleinen Paketen per WP-Cron).

### Behoben
- **Modul-Leiste:** Wurde ein ausgeschaltetes Modul auf seiner eigenen Seite eingeschaltet, zeigte Chrome nach dem Neuladen manchmal noch den Hinweis „ausgeschaltet“ (die Seite kam aus dem Vorlade-Speicher). Die Seite wird jetzt immer frisch geladen.

## [1.36.0] – 2026-10-29

### Neu
- **SEO → Archive und Sonderseiten:** Eigener Hauptschalter (nach dem Update aus = WordPress-Standard). Eingeschaltet lässt sich pro Bereich festlegen, ob er in Google erscheint: Kategorien, Schlagwörter, Datumsarchive, Autorenarchive, Anhangseiten, Elementor-Vorlagen und Elementor-Landingpages. Ausgeschaltete Bereiche bekommen „noindex“ und verschwinden aus der WordPress-Sitemap (Autoren-Sitemap entfällt, sobald Autorenarchive nicht in Google sollen). Empfohlene Werte sind vorausgewählt: Kategorien an, Schlagwörter/Datum/Autoren aus, Anhangseiten weiterleiten, Elementor-Vorlagen aus, Landingpages an.
  - Autorenarchive können ganz abgeschaltet werden („Seite nicht gefunden“). Dann leitet auch `?author=1` nicht mehr auf den Benutzernamen weiter.
  - Anhangseiten leiten auf Wunsch per 301 direkt auf die Datei weiter. Eigene Weiterleitungen im Modul „Weiterleitungen“ haben Vorrang.
- **SEO → SEO-Übersicht:** Neue Unterseite (Umschalter „Einstellungen | SEO-Übersicht“ oben im SEO-Modul). Alle Seiten und Beiträge mit SEO-Titel, Beschreibung und Fokus-Keyword in einer Tabelle, direkt bearbeitbar. Gespeichert wird sofort beim Verlassen eines Feldes (oder mit Enter), mit kurzer Bestätigung „Gespeichert“ an der Zeile; Escape verwirft die Eingabe. Leere Felder zeigen grau, was Google automatisch bekommt. Zeichenzähler mit Bewertung (Titel 30–60, Beschreibung 120–160 Zeichen), SEO-Bewertung wird nach jeder Änderung neu berechnet. Reiter Seiten/Beiträge, Suche nach Titel und Filter (ohne eigenen Titel, ohne Beschreibung, ohne Keyword, Titel oder Beschreibung zu kurz/lang, noindex). Nur für Administratoren.

## [1.35.0] – 2026-10-29

### Geändert
- **Voraussetzung:** Das Plugin benötigt jetzt mindestens **PHP 8.2** (bisher 8.0). PHP 8.0 und 8.1 erhalten keine Sicherheitsupdates mehr. Auf Servern mit älterem PHP bietet WordPress das Update gar nicht erst an; wird die ZIP-Datei trotzdem hochgeladen, zeigt das Plugin nur einen Hinweis und bleibt untätig, bis PHP aktualisiert ist. Einstellungen bleiben erhalten.

## [1.34.1] – 2026-10-29

### Geändert
- **Plugin-Name:** In der Plugin-Übersicht heißt das Plugin jetzt „MB All-In-One“ (wie im Dashboard). Ordner, Dateiname und alle Einstellungen bleiben unverändert.

## [1.34.0] – 2026-10-29

### Entfernt
- **Weiterleitungen → „404-Seiten auf die Startseite umleiten“:** Nicht gefundene Seiten zeigen wieder die normale 404-Seite mit dem richtigen Status „404“. Google wertet pauschale Umleitungen auf die Startseite als „Soft 404“; eine saubere 404-Seite ist besser. Wichtige alte Adressen leitet man weiterhin gezielt weiter – das 404-Protokoll zeigt, welche das sind. War die Funktion eingeschaltet, ist sie nach dem Update einfach aus; alle Weiterleitungen und das Protokoll bleiben erhalten.

## [1.33.1] – 2026-10-29

### Geändert
- **SEO:** Die Box im Editor heißt nur noch „SEO“ (ohne „MediaBees“).
- **Connector:** Im Status stehen Cockpit-Adresse, Site-ID und „Verbunden seit“ nicht mehr. Die Karte „Verbindung“ (Cockpit-URL, manuelles Verbinden) erscheint nur noch, solange die Website nicht verbunden ist. Beim Speichern der Optionen bleibt die Cockpit-Adresse erhalten.

## [1.33.0] – 2026-10-27

### Neu
- **SEO → Übernahme:** jetzt auch **allgemeine Einstellungen** aus Yoast SEO und Rank Math (Haken „Allgemeine Einstellungen übernehmen“, vorausgewählt):
  - **Firmenangaben** für Google: Name, Logo, Profil-Links (Yoast: Facebook, X/Twitter, weitere Profile). Aus Rank Math zusätzlich Unternehmensart (z. B. Zahnarztpraxis), Adresse, Telefon, E-Mail, Koordinaten, Preisklasse und Öffnungszeiten.
  - **Verifizierung** für Google, Bing und Pinterest.
  - **Standard-Bild** für Social Media.
  - **Trennzeichen** im Seitentitel – nur, solange hier noch der Standard „|“ eingestellt ist.
  - Wie bei den Seiten gilt: Übernommen wird nur, was hier noch leer ist; eigene Angaben bleiben unverändert. Personen-Profile (statt Unternehmen) werden nicht übernommen.

## [1.32.0] – 2026-10-27

### Neu
- **SEO → Übernahme aus anderen SEO-Plugins:** Übernimmt die Daten von **Yoast SEO** und **Rank Math** für Seiten und Beiträge – das andere Plugin muss dafür nicht aktiv sein.
  - SEO-Titel, Meta-Beschreibung, Fokus-Keywords (bei Yoast Premium und Rank Math auch mehrere), Canonical-URL, noindex/nofollow sowie Social-Media-Titel, -Beschreibung und -Bild.
  - Übernommen wird nur, was hier noch leer ist; vorhandene Angaben bleiben unverändert. Die Übernahme lässt sich gefahrlos wiederholen. Danach wird die SEO-Analyse der Seiten aktualisiert.
  - Platzhalter wie `%%title%%`, `%%sep%%`, `%sitename%` oder `%currentyear%` werden in festen Text umgewandelt. Besteht ein Titel oder eine Beschreibung nur aus Platzhaltern (Standardmuster), bleibt das Feld leer und der automatische Wert dieses Plugins gilt.
  - **Weiterleitungen** aus Yoast SEO Premium und Rank Math werden auf Wunsch ins Modul „Weiterleitungen“ übernommen (nur einfache, aktive Weiterleitungen; 307 wird zu 302, 451 zu 410). Vorhandene Weiterleitungen bleiben unverändert.

## [1.31.0] – 2026-10-16

### Neu
- **Optimierungen → Fußzeile im Admin-Bereich ausblenden** (standardmäßig aus): Entfernt unten im Admin-Bereich „Danke für dein Vertrauen in WordPress.“ und die WordPress-Versionsnummer – für alle Benutzer.

## [1.30.2] – 2026-10-16

### Geändert
- Logo und „All-In-One“ oben in der Modul-Leiste entfallen – die Leiste beginnt direkt mit der Suche.

### Behoben
- Die Modul-Leiste rutschte beim Scrollen ganz nach unten ein Stück nach oben. Sie steht jetzt immer fest, auch bei eingeklapptem WordPress-Menü; der Kopfbereich steht auf gleicher Höhe, und die WordPress-Fußzeile liegt nicht mehr hinter der Leiste.

## [1.30.1] – 2026-10-16

### Geändert
- Die Versionsnummer steht jetzt am Button „Patchnotes“ unten in der Leiste statt oben neben dem Logo.
- Die Einstellungen rechts neben der Leiste nutzen die volle Breite.

## [1.30.0] – 2026-10-16

### Neu
- **Neue Oberfläche mit Modul-Leiste** auf allen Seiten des Plugins (im dunklen MediaBees-Design):
  - Links eine feste Leiste mit Logo, Version und Suche, darunter alle Module in Gruppen (SEO & Inhalte, Design & Funktionen, Sicherheit & Technik, Daten) – jeweils Name und Schalter. Rechts daneben die Einstellungen des gewählten Moduls.
  - Schalter speichern sofort. Ausgeschaltete Module stehen blasser an ihrem Platz; ein Klick zeigt Beschreibung und „Modul einschalten“.
  - **Zahlen und Warnpunkte:** Link-Prüfung zeigt die Zahl defekter Links; ein gelber Punkt erscheint bei SMTP (letzte E-Mail fehlgeschlagen oder anderes Mail-Plugin aktiv) und Connector (nicht verbunden oder Einzel-Plugin noch aktiv).
  - „Einstellungen“ und „Patchnotes“ stehen fest unten in der Leiste; nur die Modulliste scrollt.
  - Suche filtert die Leiste beim Tippen (auch nach Stichworten), Enter öffnet das erste Ergebnis, Escape leert.
  - Schneller Wechsel: Module werden beim Überfahren vorgeladen (Chrome/Edge), der Inhalt blendet weich über, Scrollposition und Suchbegriff der Leiste bleiben erhalten.
  - Auf kleineren Bildschirmen klappt die Leiste über den Button „Module“ auf.
- **Übersicht** statt Modul-Kacheln: Anzahl aktiver Module, „Braucht Aufmerksamkeit“ (z. B. defekte Links, fehlgeschlagene E-Mail) und der Status aller eingeschalteten Module.

### Geändert
- Der Kopfbereich zeigt Symbol und Namen des Moduls; Logo und Version sitzen jetzt oben in der Leiste. Redakteure sehen auf ihren Seiten (z. B. Statistik) weiterhin nur den Inhalt, ohne Modul-Leiste.

## [1.29.1] – 2026-10-16

### Geändert
- **Link-Prüfung:** Die rote Zahl defekter Links am Menüpunkt „Einstellungen → MB All-In-One“ entfällt samt Schalter – der Hinweis steht nur noch in der Dashboard-Kachel.
- **Link-Prüfung:** „Mit Elementor bearbeiten“ öffnet in einem neuen Tab.
- Plugin-Name in der Plugin-Übersicht: **MediaBees All-In-One**.

## [1.29.0] – 2026-10-16

### Neu
- **Modul „Link-Prüfung“** (standardmäßig aus, nur für Administratoren): findet Links auf der eigenen Website, die ins Leere führen, und fehlende Bilder.
  - Durchsucht veröffentlichte Seiten, Beiträge und weitere öffentliche Inhaltstypen, Elementor-Inhalte und -Vorlagen (Header, Footer, Popups …) sowie eigene Links in Menüs. Nur interne Links; Links zu anderen Websites werden nicht geprüft.
  - Geprüft wird wie ein nicht angemeldeter Besucher. Jede Adresse nur einmal; Bilder und Dateien aus der Mediathek werden direkt auf dem Server nachgesehen.
  - **Defekt:** Seite nicht gefunden (404), entfernt (410), Serverfehler, fehlende Datei, Weiterleitungsschleife. **Hinweis:** Link führt über eine Weiterleitung oder ließ sich nicht prüfen.
  - Einmal pro Woche nachts automatisch (in kleinen Paketen im Hintergrund) und jederzeit per „Jetzt prüfen“ mit Fortschrittsanzeige.
  - Ergebnisliste mit Fundstellen (Seite, Linktext bzw. Alt-Text, „Mit Elementor bearbeiten“ / „Bearbeiten“), „Weiterleitung anlegen“ (füllt die alte Adresse im Modul „Weiterleitungen“ vor), „Aufrufen“ und „Ausblenden“ für Fehlalarme.
  - **Dashboard-Kachel:** grün „Alle Adressen in Ordnung“, rot mit Anzahl und den ersten Treffern, oder „Noch nicht geprüft“. Dazu eine rote Zahl an „Einstellungen → MB All-In-One“ (abschaltbar).
  - Bricht mit verständlicher Meldung ab, wenn die Website sich nicht selbst abrufen kann (z. B. Wartungsmodus oder HTTP-Passwortschutz) – das letzte Ergebnis bleibt erhalten.

### Geändert
- **Weiterleitungen:** Abrufe der Link-Prüfung landen nicht im 404-Protokoll und werden nicht auf die Startseite umgeleitet. Das Formular „Neue Weiterleitung“ lässt sich über die Adresse vorbelegen.

## [1.28.1] – 2026-10-16

### Geändert
- **Medien → Datei ersetzen:** Der Knopf „Neue Datei hochladen“ im Mediathek-Fenster öffnet jetzt im gleichen Tab statt in einem neuen.

## [1.28.0] – 2026-10-16

### Neu
- **Medien → Datei ersetzen** (standardmäßig aus): Eine Datei der Mediathek gegen eine neue Fassung austauschen – z. B. eine aktualisierte Preisliste oder ein neues Foto.
  - ID und Adresse bleiben gleich, deshalb erscheint die neue Datei überall automatisch, auch in Elementor. Titel, Alternativtext, Beschreibung und Ordner bleiben erhalten.
  - Nur der gleiche Dateityp ist erlaubt; bei WebP-Bildern mit eingeschalteter Umwandlung auch JPG und PNG (werden zu WebP).
  - Die bisherige Datei, ihre Vorschaubilder und ein evtl. aufbewahrtes Original werden gelöscht; die Vorschaubilder werden neu erzeugt, der Elementor-Cache wird geleert.
  - Die Bildoptimierung läuft wie bei einem normalen Upload; die Ausrichtung von Handyfotos wird übernommen, ohne dass sich der Dateiname ändert.
  - Erreichbar über „Datei ersetzen“ in den Datei-Details (auch im Mediathek-Fenster von Elementor), auf der Bearbeiten-Seite und in der Listenansicht. Ersetzen darf, wer die Datei auch bearbeiten darf.
  - Zeigt an, wann und von wem eine Datei zuletzt ersetzt wurde.

## [1.27.0] – 2026-10-13

### Neu
- **Sicherheit → Security-Header** (standardmäßig aus, Knopf „Empfohlene Einstellung übernehmen“ schaltet alle risikoarmen ein):
  - X-Content-Type-Options (nosniff), Referrer-Policy (strict-origin-when-cross-origin), X-Frame-Options (SAMEORIGIN), Permissions-Policy (Kamera, Mikrofon, Standort, USB und Topics gesperrt; Vollbild, Autoplay und Bezahl-Buttons bleiben erlaubt).
  - Content-Security-Policy als Grundschutz: object-src 'none', base-uri 'self', frame-ancestors 'self' und bei HTTPS upgrade-insecure-requests – ohne Einschränkungen für Skripte, Schriften oder Elementor.
  - HSTS mit wählbarer Laufzeit (5 Minuten zum Testen bis 1 Jahr) und optional für Subdomains, deutlicher Warnhinweis; wird nur über HTTPS gesendet.
  - PHP-Version verbergen (X-Powered-By entfernen).
  - Gilt für Frontend, Anmeldeseite und Backend; der eigene Schutz von WordPress auf Anmeldeseite und im Backend bleibt erhalten, nichts wird doppelt gesendet.
  - **Header prüfen:** ruft die Startseite wie ein Besucher ab und zeigt, welche Header wirklich ankommen, fehlen (z. B. wegen Seiten-Cache) oder doppelt vom Hoster/Cloudflare kommen.
  - **nginx-Block** mit den aktuellen Einstellungen zum Kopieren – für Seiten, die ein Cache-Plugin ohne PHP ausliefert.

## [1.26.0] – 2026-10-09

### Neu
- **Sicherheit → Login-Schutz** (standardmäßig an, sobald das Modul „Sicherheit“ aktiv ist): Nach zu vielen falschen Anmeldungen wird die IP-Adresse vorübergehend gesperrt – auch mit dem richtigen Passwort ist dann keine Anmeldung möglich.
  - Einstellbar: Fehlversuche bis zur Sperre (empfohlen 5), Zeitfenster (15 Minuten), Dauer der Sperre (30 Minuten), lange Sperre nach mehreren Sperren in 24 Stunden (ab 3 Sperren, 24 Stunden).
  - Gilt für die Anmeldeseite (auch unter eigener Login-Adresse), Anmelde-Formulare von Plugins, XML-RPC und App-Passwörter (REST-API).
  - Neutrale Fehlermeldung, die nicht verrät, ob ein Benutzername existiert; Hinweis auf die verbleibenden Versuche.
  - Freigabeliste für eigene IP-Adressen und Netze (mit Knopf „Eigene IP eintragen“), Liste der gesperrten IPs mit „Entsperren“, Protokoll der letzten Ereignisse (höchstens 30 Tage).
  - Echte Besucher-IP auch hinter Cloudflare und Proxys; gefälschte Kopfzeilen werden ignoriert. IPv6 wird je Anschluss (/64-Netz) gezählt.
  - Notbremse bei Selbstaussperrung: `define( 'MBAIO_DISABLE_LOGIN_GUARD', true );` in der wp-config.php.
- **Medien → Bildoptimierung beim Hochladen** (nur neue Uploads, standardmäßig aus): JPG und PNG werden in WebP umgewandelt und ersetzt (ist WebP größer, bleibt das Original), zu große Bilder auf eine Maximalgröße verkleinert (ohne zusätzliches Riesen-Original) und Kameradaten (EXIF, GPS) entfernt – mit richtiger Ausrichtung. Qualität einstellbar, Server-Check, Ersparnis pro Bild und insgesamt.
- **Medien → SVG-Upload** (standardmäßig aus): für ausgewählte Rollen (Standard: Administratoren und Redakteure). Jede Datei wird vor dem Speichern bereinigt (Positivliste; Skripte, Event-Handler, externe Verweise, eingebettetes HTML, gefährliches CSS und Entitäten werden entfernt bzw. die Datei abgelehnt). Vorschau und Maße in Mediathek, Block-Editor und Elementor.

### Geändert
- Das Modul **„Medienordner“ heißt jetzt „Medien“**. Bestehende Ordner und Einstellungen bleiben erhalten; die Ordner lassen sich jetzt einzeln abschalten.
- **Statistik:** Ermittlung der Besucher-IP vereinheitlicht und gehärtet (gleiche Logik wie beim Login-Schutz).

## [1.25.1] – 2026-10-09

### Geändert
- **Optimierungen → Admin-Menü:** Trennlinien reichen jetzt ohne seitlichen Abstand bis an den linken und rechten Rand des Menüs. Eine Überschrift behält links 12 px Abstand, die Linie dahinter läuft bis zum rechten Rand.

## [1.25.0] – 2026-10-09

### Neu
- Neues Modul **Barrierefreiheit** (standardmäßig aus): Ein Button auf der Website öffnet ein Menü, mit dem Besucher die Darstellung an ihre Bedürfnisse anpassen – ähnlich wie „Ally“ von Elementor, aber komplett lokal.
  - **Lesbarkeit:** Schriftgröße in 5 Stufen (funktioniert auch mit festen Pixelgrößen aus Elementor, inkl. nachgeladener Inhalte und nach Änderung der Fenstergröße), Zeilenabstand, Zeichenabstand, lesbare Schrift, Text linksbündig.
  - **Kontrast & Farben:** Hoher Kontrast, Dunkel, Hell, Graustufen, Farben umkehren (Fotos und Videos bleiben dabei normal).
  - **Orientierung:** Links und Überschriften hervorheben, Lesehilfe-Linie, Lesemaske, großer Mauszeiger, Seitenübersicht mit Sprungliste der Überschriften (berücksichtigt feste Kopfbereiche).
  - **Ruhe:** Animationen stoppen (auch Videos, Slider, Elementor-Einblendungen, Smooth Scroll und Lauftext), Bilder ausblenden (Hintergrundbilder bekommen eine ruhige Fläche passend zur Schriftfarbe).
  - Einstellungen gelten auf allen Seiten und werden nur im Browser des Besuchers gespeichert (localStorage) – keine Cookies, keine externen Dienste. Textbaustein für die Datenschutzerklärung mit Kopier-Knopf.
  - Button: Farben, Größe, Ecke, Abstände, auf Smartphones bzw. Desktop ausblendbar; Live-Vorschau, Kontrast-Warnung und Hinweis, wenn „Back to Top“ in derselben Ecke sitzt. Jede Funktion einzeln abschaltbar.
  - Widget selbst barrierefrei: vollständig per Tastatur bedienbar (Escape schließt, Fokus kehrt zurück), Screenreader-Ansagen, Optionsfelder für den Kontrast, große Klickflächen, Unterstützung für „Bewegung reduzieren“ und Kontrastmodus von Windows.
  - Technik: Widget im Shadow DOM (Theme- und Elementor-Styles verändern es nicht), Anpassungs-CSS wird nur geladen, wenn ein Besucher etwas eingestellt hat; keine Ausgabe im Elementor-Editor; Ausnahmen für WP Rocket, LiteSpeed und Cloudflare Rocket Loader.

### Geändert
- **Smooth Scroll, Lauftext, Back to Top** reagieren auf „Animationen stoppen“ im Barrierefreiheits-Widget.

## [1.24.2] – 2026-10-09

### Geändert
- **Optimierungen → Admin-Menü:** Abstand über und unter den Trennlinien von 10 auf 5 px verringert.

## [1.24.1] – 2026-10-09

### Geändert
- **Optimierungen → Admin-Menü:** Mit „Trennlinie hinzufügen“ lassen sich eigene Trennlinien anlegen, frei verschieben, ausblenden und wieder entfernen (bis zu 30). Jede Trennlinie kann eine kleine Überschrift bekommen (z. B. „Shop“), die in Großbuchstaben links neben der Linie steht; im eingeklappten Menü bleibt nur die Linie.
- Die vorhandenen Trenner von WordPress werden ebenfalls als dünne Linie angezeigt und können auch eine Überschrift bekommen. Die Linienfarbe passt sich dem Admin-Farbschema an.
- Stehen zwei Trennlinien direkt hintereinander (oder nur ausgeblendete Menüpunkte dazwischen), wird daraus eine – die mit Überschrift bleibt erhalten.

## [1.24.0] – 2026-10-09

### Neu
- Neues Modul **Statistik** (standardmäßig aus): Seitenaufrufe und Besucher direkt auf dem eigenen Server – ohne Cookies, ohne externe Dienste, ohne gespeicherte IP-Adressen.
  - Zahlen: Aufrufe, Besucher, Aufrufe pro Besucher (mit Vergleich zum Vorzeitraum), Verlauf als Diagramm, meistbesuchte Seiten, Herkunft (Suchmaschinen, soziale Netzwerke, andere Websites, direkt) und Geräte (Desktop, Smartphone, Tablet).
  - Zeiträume: Heute, Gestern, 7 und 30 Tage, dieser und letzter Monat, dieses Jahr, 12 Monate oder frei wählbar; ab 3 Monaten nach Monaten zusammengefasst.
  - **Kachel auf dem WordPress-Dashboard** mit Heute / 7 / 30 Tagen, Mini-Diagramm und den 5 meistbesuchten Seiten.
  - **CSV-Export** (Tageswerte, Seiten, Herkunft & Geräte) für Excel – mit Schutz vor Formel-Einschleusung.
  - Sehen dürfen Administratoren und Redakteure; alle Daten löschen nur Administratoren.
  - Datenschutz: Besucher werden pro Tag über einen verschlüsselten Wert aus IP-Adresse und Browserkennung gezählt; der Zufallsschlüssel wechselt täglich und wird samt Tageswerten am Folgetag gelöscht. Gespeichert werden nur zusammengefasste Tageszahlen, Seitenpfade ohne Parameter und bei Verweisen nur der Name der Website. Zahlen werden nach 25 Monaten automatisch gelöscht. Textbaustein für die Datenschutzerklärung mit Kopier-Knopf.
  - Nicht gezählt werden angemeldete Benutzer, Bots und Messwerkzeuge (z. B. PageSpeed/Lighthouse), 404-Seiten, Vorschauen und der Elementor-Editor.
  - Schutz vor gefälschten Aufrufen: Seitenpfad und Seiten-ID sind vom Server signiert, Aufrufe von fremden Websites werden verworfen; Cloudflare wird erkannt.
  - Schnell: winziges Inline-Skript (unter 1 KB, keine zusätzliche Datei), Zählung per `sendBeacon` nach dem Laden; funktioniert mit Seiten-Caches.

## [1.23.1] – 2026-10-09

### Geändert
- **Spamschutz:** Das kleine Skript (Browser-Nachweis, Honigtopf) lädt nur noch auf Seiten, auf denen tatsächlich ein Elementor-Formular ausgegeben wird – auch in Popups, Kopf-/Fußbereich und Vorlagen. Seiten ohne Formular laden nichts mehr davon. Über den Filter `mbaio_spam_load_everywhere` lässt es sich bei Bedarf wieder überall laden.

## [1.23.0] – 2026-10-09

### Neu
- Neues Modul **Code Snippets** (standardmäßig aus): eigener Code für Tracking, Pixel, Chat-Widgets, Meta-Tags oder CSS.
  - Arten **HTML, JavaScript, CSS** – bei JavaScript und CSS werden `<script>` bzw. `<style>` automatisch ergänzt.
  - Positionen **Kopfbereich (`<head>`)**, **Anfang des `<body>`** (`wp_body_open`, mit Ersatz am Seitenende für Themes ohne diesen Hook) und **Ende des `<body>`**.
  - Seiten: **auf allen Seiten**, **nur Startseite**, **nur ausgewählte** oder **alle außer ausgewählten** Seiten/Beiträge/Inhalte (Suche mit Auswahlliste).
  - Code-Editor mit Farbhervorhebung im MediaBees-Design, Reihenfolge je Position, jedes Snippet einzeln an- und ausschaltbar.
  - Hinweis, wenn im `<head>` sichtbare Elemente (z. B. `<div>`, `<iframe>`) stehen.
  - Keine Ausgabe im Elementor-Editor; Seiten-Cache gängiger Cache-Plugins wird nach Änderungen geleert.
  - Sicherheit: Snippets anlegen und ändern dürfen nur Administratoren mit dem Recht „unfiltered_html“; kein PHP-Code.

## [1.22.0] – 2026-10-09

### Neu
- Neues Modul **Medienordner** (standardmäßig aus): Ordner und Unterordner für die Mediathek.
  - **Virtuelle Ordner:** Dateien bleiben auf dem Server, wo sie sind – Bild-Adressen ändern sich nie.
  - **Ordnerleiste** links neben der Mediathek (Raster und Liste) und in jedem Mediathek-Fenster – auch beim Bild-Auswählen in **Elementor**, im Block-Editor und bei ACF. Mit „Alle Dateien“, „Ohne Ordner“ und Anzahl der Dateien.
  - Ordner **anlegen, umbenennen, löschen, verschieben** und **frei per Drag & Drop anordnen** oder verschachteln; ohne Maus über das Menü „…“ (Unterordner, Umbenennen, Nach oben/unten, Verschieben nach …, Löschen) und per Tastatur (Pfeiltasten, F2, Entf).
  - **Dateien einsortieren** per Drag & Drop (in der Mehrfachauswahl mehrere auf einmal), über „In Ordner verschieben“ (Raster-Mehrfachauswahl und Sammelaktion der Liste) oder über das Feld „Ordner“ in den Datei-Details.
  - **Hochladen in den geöffneten Ordner** – auch über den Reiter „Dateien hochladen“ im Mediathek-Fenster.
  - Listenansicht mit Spalte und Filter „Ordner“.
  - Löschen eines Ordners entfernt seine Unterordner; die Dateien bleiben erhalten und landen in „Ohne Ordner“.
  - **Rechte:** Dateien einsortieren darf jeder, der Medien hochladen darf; Ordner verwalten dürfen Redakteure und Administratoren. Die Ordner gelten für alle gemeinsam.
  - **Übernahme** aus FileBird, Real Media Library, HappyFiles, WP Media Folder und Folders (Premio) – auch wenn das Plugin nicht mehr aktiv ist; wiederholbar ohne Doppelungen.
  - Beim Deinstallieren werden nur die Ordner entfernt, nie Dateien.

## [1.21.0] – 2026-10-08

### Neu
- Neues Modul **Connector** (standardmäßig aus): verbindet die Website mit dem MediaBees Cockpit. Die Funktionen des Einzel-Plugins „MediaBees Connector“ 1.9.1 sind übernommen:
  - **Automatisch verbinden** beim Einschalten, Selbstheilung (stündlich bzw. gedrosselt alle 5 Minuten), neue Registrierung, wenn das Cockpit den Token ablehnt (401), und Erkennung geklonter Installationen.
  - **Stündlicher Heartbeat** und **täglicher Bericht**: Zustand (Versionen, Theme, aktive Plugins mit Update-Verlauf), verfügbare Updates, SEO-Angaben, Backup-Status (WPvivid).
  - **REST-Endpunkte** unter `mediabees-connector/v1` (unverändert): Status, Ping, Medien und Alt-Texte, Seiten und SEO-Angaben, Search-Console-Bestätigungsdatei, Caches/Sitemap leeren, WPvivid-Backup-Policy. Eine REST-Sperre anderer Plugins wird nur für diesen Namespace und nur mit gültigem Token aufgehoben.
  - Einstellungsseite und **Diagnose** (WordPress, Sicherheit, SEO, Backups, Updates, Plugin-Update-Verlauf, Protokoll) im MediaBees-Design.
- **Umstieg ohne Neuverbindung:** Beim Einschalten wird das Einzel-Plugin deaktiviert; Site-ID, Token, Protokoll und Cron-Jobs werden weiterverwendet. Im Cockpit entsteht kein doppelter Eintrag.
- **SEO-Tools des Cockpits** lesen und schreiben SEO-Titel, Beschreibung und Fokus-Keyword im **SEO-Modul** dieses Plugins, sofern es eingeschaltet ist (sonst wie bisher Yoast SEO/Rank Math). Die SEO-Analyse wird danach aktualisiert. Der Google-Bestätigungscode aus dem SEO-Modul wird ans Cockpit gemeldet.

### Geändert gegenüber dem Einzel-Plugin
- **Mail-Relay entfällt** – E-Mails laufen über das Modul „SMTP“. Der Endpunkt `/mail-relay` meldet „aus“ und erkennt das SMTP-Modul.
- „Verbindung trennen“ bleibt getrennt, bis wieder verbunden wird (vorher verband sich die Website nach 5 Minuten selbst neu).
- Debug-Modus protokolliert jetzt auch erfolgreiche Übertragungen.
- Sicherheit: Die Search-Console-Datei darf nur den Google-Inhalt enthalten; XML-RPC-Status wird über den WordPress-Filter ermittelt (erkennt auch das Modul „Sicherheit“); Verbindungen zum Cockpit nur über sichere Anfragen.

### Behoben
- Spamschutz: Beim Plugin-Update erschien mit aktiviertem WP_DEBUG der Hinweis „Translation loading … triggered too early“.

## [1.20.0] – 2026-10-08

### Neu
- Optimierungen → **Admin-Bar aufräumen**: neue Auswahl **„Suche entfernen“**. Blendet den Such-Button (⌘K / Strg+K) im Admin-Bereich und das Suchfeld im Frontend aus. Die Befehlspalette lässt sich per Tastenkürzel weiter öffnen. Bei bestehenden Installationen ist die Auswahl zunächst aus, damit sich nichts unbemerkt ändert.

## [1.19.0] – 2026-10-08

### Geändert
- **Dashboard: Module schalten ohne Speichern.** Ein Klick auf den Schalter speichert sofort; kurz erscheint „✓ Gespeichert“. Der Button „Einstellungen speichern“ im Dashboard entfällt. Klappt das Speichern nicht (z. B. abgelaufene Sitzung), springt der Schalter zurück und eine Meldung erklärt, was zu tun ist. Screenreader sagen „Modul … eingeschaltet/ausgeschaltet“ an.
- **„Einstellungen“ auch bei ausgeschalteten Modulen.** Module lassen sich vorab einrichten, bevor sie eingeschaltet werden. Ein Hinweis oben auf der Seite zeigt, dass das Modul noch aus ist, mit Button **„Modul einschalten“**.
- Lauftext: Ist das Modul aus, ist die Einstellungsseite nur für Administratoren erreichbar (Redakteure erst, wenn es eingeschaltet ist). Texte eines noch aktiven Einzel-Plugins werden auch beim Vorab-Einrichten übernommen.

## [1.18.0] – 2026-10-06

### Neu
- Neues Modul **Spamschutz** (standardmäßig aus): schützt alle Elementor-Pro-Formulare automatisch – ohne Captcha, ohne externe Dienste, ohne Cookies, ohne Änderungen an den Formularen.
  - **Unsichtbare Prüfungen** gegen Bots: Honigtopf-Feld, signierter Browser-Nachweis (wird beim Laden der Seite abgeholt, funktioniert auch mit Seiten-Cache) und Mindestzeit zwischen Seitenaufruf und Absenden (Standard 3 Sekunden). Erkannte Bots sehen „Vielen Dank“, es wird aber nichts verschickt.
  - **Inhaltsregeln** mit sichtbarer, anpassbarer Fehlermeldung: Links begrenzen (Standard: höchstens 2), keine Links im Namensfeld, fremde Schriftzeichen (Kyrillisch, Chinesisch, Japanisch, Koreanisch), Sperrwörter (vorbefüllte, editierbare Liste; ganze Wörter, Groß-/Kleinschreibung egal).
  - **Sendebremse**: höchstens 5 Nachrichten pro Stunde und Absender (einstellbar). Gespeichert wird nur kurzzeitig ein verschlüsselter Wert aus der IP-Adresse, nie die IP selbst.
  - **Spam-Protokoll** mit Grund und Inhalt, automatisch gelöscht nach 30 Tagen (einstellbar), keine IP-Adressen. Versehentlich blockierte Anfragen lassen sich per **„Zustellen“** an den E-Mail-Empfänger des Formulars schicken (mit Reply-To an den Absender).
  - Zähler „Spam-Nachrichten abgewehrt“; angemeldete Redakteure werden nicht geprüft (abschaltbar, praktisch zum Testen).

## [1.17.0] – 2026-10-06

### Neu
- **Sicherheit – Kurzadresse /admin zur Anmeldung** (standardmäßig aus, in der Karte „Anmeldung“): Wer `/admin` aufruft, landet auf der Anmeldeseite – bei eigener Login-Adresse auf dieser –, Angemeldete direkt im Dashboard. Groß-/Kleinschreibung und Schrägstrich am Ende sind egal; gibt es eine echte Seite „admin“, bleibt diese erreichbar.
  - Ist zugleich die eigene Login-Adresse aktiv, weist ein Hinweis darauf hin, dass `/admin` diese Adresse verrät (Bots probieren `/admin` genauso).
  - Funktioniert mit „sprechenden“ Permalinks; bei „einfachen“ Permalinks erscheint ein Hinweis.

## [1.16.0] – 2026-10-06

### Neu
- **Optimierungen – Website-Identität auf der Anmeldeseite** (standardmäßig an, auch auf bestehenden Installationen): Die Anmeldeseite zeigt das Website-Logo statt des WordPress-Logos; ein Klick darauf führt zur Startseite statt zu wordpress.org.
  - Logo aus dem Customizer bzw. Elementor „Website-Identität“, sonst das Website-Icon, ohne beides der Name der Website als Text.
  - Das Logo wird passend verkleinert (höchstens 320 × 120 Pixel), auch SVG-Logos funktionieren.
  - In den Einstellungen zeigt eine Vorschau, welches Logo verwendet wird, mit Link zum Ändern.
  - Funktioniert auch mit der eigenen Login-Adresse aus dem Modul „Sicherheit“.

## [1.15.1] – 2026-10-06

### Geändert
- Optimierungen: Der Hinweis **„Suchmaschinen blockiert“** in der Werkzeugleiste erscheint im MediaBees-Gelb (#F7C508) mit fast schwarzer Schrift statt in Rot – gut lesbar (Kontrast ca. 12 : 1), auch beim Überfahren mit der Maus und mit sichtbarem Tastatur-Fokus.

## [1.15.0] – 2026-10-06

### Neu
- **Sicherheit – Feeds abschalten** (standardmäßig aus): alle RSS-, Atom- und RDF-Feeds (Beiträge, Kategorien, Schlagwörter, Kommentare, Autoren, Suche) sind aus, die Feed-Links verschwinden aus dem Seitenkopf. Aufrufe von Feed-Adressen werden dauerhaft (301) auf die passende Seite weitergeleitet – z. B. `/kategorie/news/feed/` auf `/kategorie/news/` –, damit keine 404-Fehler entstehen. Eigene Weiterleitungen aus dem Modul „Weiterleitungen“ haben Vorrang.
- **Sicherheit – Einbettungen abschalten** (standardmäßig aus): andere Websites können die eigenen Seiten nicht mehr als Vorschau-Karte einbetten (oEmbed-Links im Seitenkopf, REST-Endpunkt und `/embed/`-Adressen entfallen; `/embed/` leitet auf den Beitrag um). Auf der Website werden nur noch bekannte Anbieter wie YouTube, Vimeo oder Spotify eingebettet. Das Skript `wp-embed` und der Block „WordPress einbetten“ entfallen; YouTube-/Vimeo-Blöcke und Elementor-Video-Widgets funktionieren weiter.

### Geändert
- Beschreibung des Sicherheits-Moduls im Dashboard nennt alle Funktionen.

## [1.14.1] – 2026-10-06

### Geändert
- **Lauftext:** kein eigener Menüpunkt mehr im WordPress-Menü. Die Seite ist wie alle Module über Einstellungen → MB All-In-One erreichbar; Redakteure kommen über „Lauftext“ in der schwarzen Admin-Leiste hin (Status, Ein/Aus, „Texte bearbeiten“).
- **Farbfelder (Lauftext und Back to Top):** neben dem Farbwähler steht jetzt ein direkt bearbeitbarer **HEX-Code**. Eingaben wie `#F7C508`, `f7c508` oder die Kurzform `#ABC` werden sofort übernommen (auch in die Vorschau); ungültige Eingaben werden markiert und verhindern das Speichern. Der Farbwähler des Browsers selbst lässt sich von einer Website aus nicht auf HEX umstellen.

## [1.14.0] – 2026-10-06

### Neu
- Neues Modul **Lauftext** (standardmäßig aus) – alle Funktionen des Einzel-Plugins „MediaBees Lauftext“ 2.1.0:
  - Hinweisleiste bzw. Laufband ganz oben auf der Website, **mehrere Texte** (jeweils an/aus, mit eigenem Zeitplan „von/bis“ und optionalem Link; fett/kursiv erlaubt), **Zeitplan für die ganze Leiste**.
  - Laufband oder fest stehend (Texte wechseln alle 6 Sekunden), Schild-Text, drei Geschwindigkeiten, optional von Besuchern schließbar.
  - **Farben und Schrift automatisch von der Website** (Elementor „Globale Farben/Schriften“ bzw. Theme) oder eigene Farben mit Schnellauswahl und Kontrast-Warnung.
  - **Live-Vorschau**, **Schnellschalter und Status** in der Admin-Leiste („Lauftext: AN bis …“).
  - Platzierung (nur Administratoren): automatisch oben oder per Shortcode `[mediabees_lauftext]`, z. B. im klebenden Elementor-Header; der alte Shortcode `[hinweisleiste]` funktioniert weiter. Im Elementor-Editor ist immer eine Vorschau zu sehen.
  - Seiten-Cache gängiger Cache-Plugins wird beim Speichern und zu jedem Start-/Endzeitpunkt geleert; abgelaufene Texte blenden sich im Browser selbst aus.
  - Barrierearm: pausiert bei Maus/Fokus, feste Anzeige bei „weniger Bewegung“.
  - Eigener Menüpunkt **„Lauftext“** im WordPress-Menü – auch **Redakteure** können Texte pflegen und die Leiste schalten (die übrigen Module bleiben Administratoren vorbehalten).
- **Umstieg vom Einzel-Plugin:** Beim Einschalten des Moduls werden Texte und Einstellungen aus „MediaBees Lauftext“ (bzw. der älteren „Hinweisleiste“) übernommen und das Einzel-Plugin deaktiviert. Die Daten liegen danach in einer eigenen Option – das Einzel-Plugin kann gefahrlos gelöscht werden. Markup und CSS-Klassen der Leiste sind unverändert, eigenes CSS greift weiter.

### Geändert
- Plugin-Seiten mit eigenem Menüpunkt markieren diesen Menüpunkt; der Link „Alle Module“ erscheint nur für Administratoren.

## [1.13.1] – 2026-10-06

### Geändert
- Dashboard nutzt die **volle Breite** des Bildschirms – mehr Modul-Kacheln nebeneinander. Die Modulseiten behalten ihre gut lesbare Breite.
- **Modulsuche im Kopfbereich** des Dashboards; der Kopfbereich bleibt beim Scrollen oben stehen, die Suche ist so immer erreichbar. Bei weniger Platz rutscht sie in eine eigene Zeile darunter.
- Einleitungstext, sichtbare Überschrift und Hinweistext der Suche entfernt (für Screenreader bleibt die Suche beschriftet, Escape leert sie weiterhin).

## [1.13.0] – 2026-10-06

### Neu
- **SEO – Social-Media-Vorschau (Open Graph):** Titel, Beschreibung und Bild, die LinkedIn, WhatsApp, Facebook, X & Co. beim Teilen eines Links zeigen (inkl. `twitter:card`, bei Beiträgen Veröffentlichungs-/Änderungsdatum).
  - Pro Seite in der SEO-Box: eigener Titel, eigene Beschreibung und eigenes Bild aus der Mediathek – mit Live-Vorschau im Stil einer geteilten Link-Karte. Leere Felder übernehmen SEO-Titel, Meta-Description und Beitragsbild.
  - In den SEO-Einstellungen: Ausgabe ein/aus und ein **Standardbild** für Seiten ohne eigenes Bild (Hinweis, wenn kleiner als 1200 × 630 Pixel). Sehr große Bilder werden in einer passenden Größe ab 1200 px ausgeliefert.
  - Passwortgeschützte Seiten verraten weder Text noch Beitragsbild. Jetpack-eigene Open-Graph-Tags werden abgeschaltet, damit nichts doppelt ist.
- **SEO – Firmenangaben für Google (strukturierte Daten, JSON-LD):** „Organization“ oder „LocalBusiness“ mit 28 Branchen (Elektriker, Friseur, Arztpraxis, Restaurant …), Name, Logo (Fallback: Theme-Logo bzw. Website-Icon), Telefon, E-Mail, Adresse, Koordinaten, Preisniveau, **Öffnungszeiten** (zwei Zeiträume pro Tag für die Mittagspause, auch über Mitternacht; „Montag auf Di–Fr übertragen“) und Profil-Links. Dazu die Angabe „WebSite“. Ausgabe nur auf der Startseite.
  - Prüfung der gespeicherten Angaben (z. B. fehlende Adresse bei lokalen Unternehmen), Ansicht des erzeugten Codes und Links zum Google-Test und zum Schema-Validator.
- **SEO – Website-Verifizierung:** Meta-Tags für Google Search Console, Bing Webmaster Tools und Pinterest. Es kann der Code oder gleich das komplette Meta-Tag eingefügt werden. Ausgabe nur auf der Startseite.
- **Sicherheit – WordPress-Version verstecken** (standardmäßig an, sobald das Modul aktiv ist): entfernt den Generator-Tag aus Seitenkopf und Feeds und ersetzt `?ver=<WordPress-Version>` an Skripten und Stylesheets durch ein Kürzel, das sich bei jedem Update ändert (Browser laden neue Dateien trotzdem). Gilt auch für die Anmeldeseite.
- **Sicherheit – eigene Login-Adresse** (standardmäßig aus): Die Anmeldung läuft über eine selbst gewählte Adresse, z. B. `/zugang-k7m2qx/`. `/wp-login.php`, `/wp-admin` (für nicht Angemeldete), `/login`, `/admin` und `/dashboard` zeigen eine schlichte „Seite nicht gefunden“-Seite.
  - Abmelden, „Passwort vergessen“, Links in E-Mails, Anmelde-Formulare (auch das Login-Widget von Elementor Pro) und die erneute Anmeldung nach Ablauf der Sitzung nutzen automatisch die neue Adresse. Das Kennwort-Formular geschützter Seiten funktioniert weiter, ohne die Adresse zu verraten.
  - Prüfung der Adresse (Länge, leicht zu erratende Namen wie „login“, vorhandene Seiten oder Ordner gleichen Namens); bei ungültiger Eingabe bleibt die bisherige Adresse erhalten. Zufallsvorschlag per Klick, Anzeige der neuen Adresse mit „Kopieren“.
  - **Notbremse:** `define( 'MBAIO_DISABLE_LOGIN_SLUG', true );` in der wp-config.php schaltet die Funktion ab. Bei Multisite nicht verfügbar. Funktioniert auch mit „einfachen“ Permalinks (`/?adresse`).

### Geändert
- Neue gemeinsame Bausteine für Eingabefelder und die Bildauswahl aus der Mediathek (einheitliches Design, dunkle Telefon- und Uhrzeit-Felder).
- Auswahlfelder brechen auf dem Handy in eine eigene Zeile um, statt die Seite zu verbreitern.

### Behoben
- SEO: Der Schalter „llms.txt erzeugen“ hatte dieselbe ID wie seine Karte (Beschriftung zeigte ins Leere).

## [1.12.0] – 2026-10-06

### Neu
- Neues Modul **Stammdateien** (Einstellungen → MB All-In-One → Stammdateien, standardmäßig aus): Dateien, die direkt unter der Domain liegen müssen, im Backend bearbeiten – zum Start die **robots.txt**.
  - WordPress liefert die Datei virtuell aus; auf dem Server wird keine Datei angelegt oder verändert (kein FTP, kein Schreibzugriff, keine Gefahr durch eingeschleusten Code). Der Inhalt wird als reiner Text ausgeliefert und mit dem Einstellungs-Export übertragen.
  - **Vorlage** mit WordPress-Standardregeln und Sitemap-Adresse per Klick.
  - **Prüfung** des gespeicherten Inhalts: unverständliche Zeilen, unbekannte Anweisungen, Regeln ohne „User-agent“, relative Sitemap-Adressen und eine Warnung, wenn „Disallow: /“ die ganze Website für alle Crawler sperrt.
  - Liegt bereits eine **echte robots.txt** auf dem Server (die der Webserver bevorzugt ausliefert), weist das Modul darauf hin – auch auf der Modul-Karte – und übernimmt ihren Inhalt auf Knopfdruck.
  - Hinweise bei Installation in einem Unterordner und bei „einfachen“ Permalinks.

### Geändert
- Aufklappbereiche (details) einheitlich für alle Module gestaltet.

## [1.11.1] – 2026-10-06

### Geändert
- Dashboard: Die Beschreibungen aller Module sind auf höchstens **zwei Zeilen** gekürzt, die Modul-Kacheln dadurch kompakter. Die Modulsuche findet weiterhin alle Funktionen (z. B. „Gravatar“, „Duplizieren“).

## [1.11.0] – 2026-10-06

### Neu
- Neues Modul **SMTP** (Einstellungen → MB All-In-One → SMTP, standardmäßig aus):
  - **Absender**: eigener Name und eigene Adresse statt „WordPress <wordpress@…>“. Plugins mit eigener Absenderangabe (z. B. Formulare) behalten ihre Angabe; mit **„Absender erzwingen“** gilt der eigene Absender für alle E-Mails – Antworten gehen dann per Reply-To trotzdem an den ursprünglichen Absender.
  - **SMTP-Server**: Host, Port, Sicherheit (Keine / SSL / TLS mit STARTTLS, passender Port wird vorgeschlagen), Benutzername, Passwort, „SSL-Zertifikat nicht prüfen“ und **Debug-Modus** (schreibt den Server-Dialog in die debug.log – ohne Passwort und ohne E-Mail-Inhalt).
  - **Passwort**: verschlüsselt gespeichert (libsodium, Schlüssel aus den WordPress-Sicherheitsschlüsseln), nie angezeigt, nie exportiert. Es wird nur für den Server/das Konto verwendet, für das es eingegeben wurde – ändern sich Host oder Benutzername (auch per Import) oder wird auf unverschlüsselt umgestellt, muss es neu eingegeben werden. Alternativ in der wp-config.php: `MBAIO_SMTP_HOST`, `MBAIO_SMTP_PORT`, `MBAIO_SMTP_SECURE`, `MBAIO_SMTP_USER`, `MBAIO_SMTP_PASS`.
  - Beim Versand über SMTP ist der Envelope-Absender (MAIL FROM) immer die eigene Adresse, damit SMTP-Server Formular-E-Mails nicht ablehnen und SPF/DMARC passen. (Ohne SMTP-Server bleibt er, wie der Server der Website ihn setzt.)
  - **Test-E-Mail** mit Ergebnis und einsehbarem Server-Dialog (ohne Zugangsdaten).
  - **Versandprotokoll**: Datum, Empfänger, Betreff, Status und Fehlermeldung – ohne Inhalt und Anhänge, Filter „Nur Fehler“, automatische Löschung nach 30 Tagen (einstellbar, 1–365), höchstens 5.000 Einträge.
  - Hinweise bei einem zweiten aktiven Mail-Plugin (WP Mail SMTP, FluentSMTP, Post SMTP, Easy WP SMTP), bei unverschlüsselter Anmeldung und fehlenden Sicherheitsschlüsseln.
  - Multisite: Server-Zugangsdaten nur über die wp-config.php (Administratoren einzelner Websites können E-Mails nicht über eigene Server umleiten).

### Geändert
- Eingabefelder für E-Mail, Passwort und Zahlen im Darkmode gestaltet; gemeinsame Tabellen-Stile für alle Module.
- Export/Import-Hinweis nennt, dass das SMTP-Passwort nicht übertragen wird.

## [1.10.2] – 2026-10-06

### Geändert
- Dashboard: **kleinere Schalter** auf den Modul-Karten (die Schalter auf den Modulseiten bleiben unverändert).
- Dashboard-Kopf: Der Link **„Einstellungen“** sieht jetzt genauso aus wie der Button „Patchnotes“ (heller Text, grauer Rahmen, gelb beim Überfahren).

## [1.10.1] – 2026-10-06

### Behoben
- **Back to Top**: Beim Überfahren mit der Maus verschwand das Icon, weil das Theme (z. B. Hello Elementor) bzw. die Elementor-Button-Stile Buttons beim Hover umfärben. Der Button behält jetzt beim Hover und Fokus exakt seine eingestellten Farben.

### Geändert
- Dashboard: Aktive Module zeigen ihr Icon jetzt **gelb auf leicht gelbem Hintergrund**, ausgeschaltete Module grau.

## [1.10.0] – 2026-10-06

### Neu
- Neues Modul **Back to Top** (Einstellungen → MB All-In-One → Back to Top, standardmäßig aus): runder Button „Nach oben“, dessen Rahmen sich beim Scrollen mit dem Lesefortschritt füllt (Scroll Progress).
  - **Pfeil-Stile**: Pfeil, Pfeil schmal, Winkel, Doppelwinkel, Pfeil mit Linie, Dreieck.
  - **Farben** für Icon, Hintergrund, Rahmen und Fortschritt; **Button-Größe** und **Ringstärke** in Pixeln.
  - **Position** rechts oder links unten, **Abstand** zum unteren und seitlichen Rand, **Einblenden ab** (Pixel von oben).
  - **Responsive**: auf Tablets und/oder Smartphones ausblenden – mit den Breakpoints von Elementor (Standard 768–1024 px bzw. bis 767 px).
  - **Live-Vorschau** in den Einstellungen mit Regler für den Fortschritt und dunklem Testhintergrund.
  - Scrollt weich nach oben; ist „Smooth Scroll“ aktiv, mit dessen Bewegung. Bei „Bewegung reduzieren“ springt die Seite direkt nach oben.
  - Barrierefrei: echter Button mit Beschriftung „Nach oben scrollen“, sichtbarer Tastaturfokus, im ausgeblendeten Zustand nicht per Tab erreichbar; per Tastatur ausgelöst, springt der Fokus anschließend an den Seitenanfang.
  - Kein zusätzliches CSS-File, kleines Skript (ca. 2 KB) mit `defer`; im Elementor-Editor und beim Drucken ausgeblendet.

## [1.9.0] – 2026-10-06

### Neu
- Neues Modul **Smooth Scroll** (Einstellungen → MB All-In-One → Smooth Scroll, standardmäßig aus): ersetzt das ruckartige Standard-Scrollen durch eine weiche Bewegung – mit Mausrad, Touchpad und Tastatur.
  - Bibliothek: **Lenis 1.3.26** von darkroom.engineering (MIT-Lizenz), lokal mitgeliefert – keine Verbindung zu fremden Servern, ca. 6 KB (gzip).
  - Einstellungen wie in Lenis: Art der Bewegung (weich nachlaufend per **lerp** oder feste **duration** mit **easing**), **wheelMultiplier**. Easing aus einer Liste fester Kurven von easings.net – es wird kein eingegebener Code ausgeführt.
  - **Tastatur**: Pfeiltasten, Bild auf/ab, Leertaste, Pos1/Ende scrollen ebenfalls weich. In Eingabefeldern, Buttons, Menüs, Slidern und eigenen Scrollbereichen behalten die Tasten ihre normale Funktion.
  - **Ankerlinks** (z. B. #kontakt) scrollen weich zum Ziel; Adresse und Tastaturfokus werden wie beim normalen Sprung gesetzt. Übernimmt ein anderes Skript (z. B. Elementor) den Klick, bleibt es dabei. Tabs und ähnliche Bedienelemente sind ausgenommen.
  - **Smartphones und Tablets** behalten das native Wischen.
  - **Barrierefreiheit**: Bei „Bewegung reduzieren“ im Betriebssystem wird nicht weich gescrollt.
  - Nicht aktiv im Elementor-Editor und im Customizer. Eigene Scrollbereiche (Elementor-Popups, Lightboxen, Karten, Boxen mit Scrollbalken) scrollen weiter normal; weitere Bereiche lassen sich mit der Klasse `mbaio-no-smooth-scroll` oder `data-lenis-prevent` ausnehmen.
  - **Ausnahmen**: Seiten-/Beitrags-IDs, auf denen Smooth Scroll aus sein soll.

## [1.8.0] – 2026-10-06

### Geändert
- Das Modul **„Classic Editor“ ist in „Optimierungen“ aufgegangen** und erscheint nicht mehr als eigenes Modul im Dashboard. Neue Karte „Editor“ in den Optimierungen mit dem Schalter **„Block-Editor (Gutenberg) deaktivieren“** und den bisherigen Unteroptionen „Klassische Widgets verwenden“ und „CSS des Block-Editors im Frontend nicht laden“.
  - Beim Update wird alles übernommen: War „Classic Editor“ eingeschaltet, ist die neue Funktion eingeschaltet – mit denselben Unteroptionen. Waren die Optimierungen bisher aus, werden sie eingeschaltet, aber nur mit dieser einen Funktion; alle anderen Optimierungen bleiben aus. An der Website ändert sich nichts.
  - Auch Exportdateien älterer Versionen werden beim Import entsprechend übernommen.
- Der Button **„Änderungen speichern“ am Seitenende ist entfernt** (Dashboard, Einstellungen und alle Module). Gespeichert wird über „Einstellungen speichern“ im mitlaufenden Kopfbereich; die Enter-Taste speichert weiterhin.
- Link **„← Alle Module“** ohne gelben Unterstrich und etwas größer.

## [1.7.1] – 2026-10-06

### Geändert
- Der **Kopfbereich** aller Plugin-Seiten (Übersicht, Einstellungen und alle Module) bleibt beim Scrollen oben stehen und enthält jetzt den Button **„Einstellungen speichern“** – kein Scrollen mehr bis zum Seitenende. Der Button unten bleibt zusätzlich erhalten. Auf kleinen Bildschirmen steht er in einer eigenen Zeile über die ganze Breite.
- Sprungmarken und fokussierte Felder rutschen nicht unter den mitlaufenden Kopfbereich.
- Modul-Karten: gelber Balken oben an aktiven Modulen und Unterstrich am Link „Einstellungen →“ entfernt. Aktive Module erkennt man weiterhin am Schalter, an „Aktiv“ und am gelben Symbol.

## [1.7.0] – 2026-10-06

### Neu
- Neues Modul **Weiterleitungen** (Einstellungen → MB All-In-One → Weiterleitungen):
  - **Weiterleitungs-Manager**: alte Adresse → neues Ziel, wahlweise 301 (dauerhaft), 302 (vorübergehend) oder 410 (endgültig gelöscht). Ziele können Seiten dieser Website oder externe Adressen sein, z. B. nach einem Domainwechsel.
  - Die alte Adresse muss genau übereinstimmen; Groß-/Kleinschreibung und ein Schrägstrich am Ende spielen keine Rolle. Parameter wie `?utm_source=…` werden an das Ziel weitergegeben.
  - Schutz vor Endlosschleifen (A → A und A → B → A), Startseite und WordPress-Systemadressen sind gesperrt. Eine 410-Regel hat Vorrang vor der automatischen WordPress-Weiterleitung umbenannter Beiträge.
  - Fehler im Formular erscheinen direkt am betroffenen Feld (für Screenreader angesagt, Fokus springt ins Feld); die Eingaben bleiben erhalten.
  - Aufrufe pro Weiterleitung werden gezählt, damit sichtbar ist, welche alten Adressen noch genutzt werden.
  - **404-Protokoll**: zeigt, welche Adressen ins Leere laufen – mit Anzahl, letztem Aufruf und verweisender Seite (inkl. Hinweis „interner Link“). Mit einem Klick lässt sich daraus eine Weiterleitung anlegen; der Eintrag verschwindet dann aus dem Protokoll.
  - Datenschutz: keine IP-Adressen, keine Browser-Kennungen. Tracking-Parameter (utm_…, fbclid, gclid …) und Parameter, die persönliche Daten oder Zugangsdaten enthalten können (z. B. email, token, name), werden weggelassen, ebenso alle Parameter der verweisenden Seite. Einträge werden nach 30 Tagen ohne neuen Aufruf automatisch gelöscht (einstellbar, 1–365 Tage).
  - Schutz vor Überflutung: höchstens 10.000 Einträge; ist das Protokoll voll, zählen nur noch vorhandene Einträge weiter, damit Bots mit zufälligen Adressen keine echten Einträge verdrängen. Typische Angriffs-Scans (z. B. `/.env`, Sicherungsdateien) werden nicht protokolliert.
  - **CSV-Import/-Export** für Relaunches: Liste in Excel pflegen (alte Adresse; neue Adresse; Art) und einspielen. Semikolon, Komma und Tab sowie UTF-8 und die Excel-Kodierung werden automatisch erkannt. Fehlerhafte Zeilen werden übersprungen und mit Zeilennummer gemeldet. Der Export ist gegen Formel-Einschleusung in Tabellenprogrammen geschützt.
  - Weiterleitungen und Protokoll liegen in eigenen Datenbanktabellen, damit auch tausende Weiterleitungen die Website nicht bremsen.

### Geändert
- **„404-Seiten auf die Startseite umleiten“** ist aus „Optimierungen“ in das Modul „Weiterleitungen“ umgezogen. War die Funktion eingeschaltet, wird beim Update das neue Modul automatisch eingeschaltet und die Einstellung übernommen – an der Website ändert sich nichts. Gezielte Weiterleitungen haben Vorrang, nicht gefundene Adressen landen trotzdem im Protokoll.
- Auch beim Import einer Exportdatei aus Version 1.6 wird die Einstellung entsprechend übernommen.

### Sicherheit
- Meldungen nach einem Import werden zusätzlich escaped (Inhalte stammen aus der hochgeladenen Datei).

## [1.6.0] – 2026-10-06

### Neu
- **Einstellungen exportieren/importieren** (Einstellungen → MB All-In-One → Einstellungen):
  - Export als .json-Datei mit allen Plugin-Einstellungen: Modul-Schalter, Moduloptionen, Admin-Menü und Admin-Bar.
  - Import auf einer anderen Website mit Sicherheitsabfrage. Jeder Wert wird vor dem Speichern genauso geprüft wie im Formular; unbekannte oder fehlerhafte Angaben werden ignoriert.
  - SEO-Angaben einzelner Seiten werden bewusst nicht übertragen.
- Neues Modul **Sicherheit** (standardmäßig aus) mit der ersten Funktion **XML-RPC abschalten**: sperrt xmlrpc.php (403), schaltet alle XML-RPC-Methoden ab und entfernt die Hinweise darauf aus Quelltext und HTTP-Headern. Hinweis, falls Jetpack aktiv ist (braucht XML-RPC).

### Geändert
- Das MediaBees-Logo im Kopfbereich verlinkt auf mediabees.de (öffnet in neuem Tab).

## [1.5.2] – 2026-10-06

### Behoben
- Admin-Bar aufräumen: **„Willkommen“** war unter WordPress 7.1 weiterhin zu sehen, weil der Eintrag dort erst nach unserem Aufräumen angelegt wird. Die Bereinigung läuft jetzt zusätzlich unmittelbar vor der Ausgabe der Werkzeugleiste. Auch die Screenreader-Beschriftung des Benutzermenüs enthält kein „Willkommen“ mehr.

## [1.5.1] – 2026-10-06

### Behoben
- Admin-Bar aufräumen: **„Willkommen“** stand oben rechts noch vor dem Benutzernamen. Jetzt wird alles vor dem Namen entfernt – unabhängig von Sprache und Wortlaut. Name, Profilbild und Benutzermenü bleiben.

## [1.5.0] – 2026-10-06

### Neu
- Optimierungen → **Admin-Bar aufräumen** (standardmäßig aus, gilt im Admin-Bereich und im Frontend für alle Benutzer). Einzeln wählbar, alle vorausgewählt:
  - WordPress-Logo/-Menü entfernen
  - Aktualisierungs-Zähler/-Link entfernen
  - Kommentar-Zähler/-Link entfernen
  - Menü „Neue Inhalte“ entfernen
  - „Willkommen“ entfernen (Name, Profilbild und Benutzermenü bleiben)
  - Hilfe-Tab und -Bereich entfernen

## [1.4.2] – 2026-10-06

### Geändert
- **Branding:** Das MediaBees-Logo steht jetzt oben im Kopfbereich der Übersicht und aller Modulseiten.

## [1.4.1] – 2026-10-06

### Behoben
- Admin-Menü: Der Button **„Alles anzeigen“** war zu dunkel und schlecht lesbar. Er hat jetzt dieselbe helle Schriftfarbe wie die übrigen Menüpunkte (passt sich dem gewählten Admin-Farbschema an). Im eingeschalteten Zustand ist er leicht hinterlegt.

## [1.4.0] – 2026-10-06

### Neu
- **Darkmode** für die Übersicht und alle Modulseiten. Gelb (#F7C508) bleibt der Akzent; alle Farben erfüllen die Kontrastvorgaben (WCAG AA).
- **Patchnotes** im Dashboard: Button „Patchnotes“ oben rechts zeigt die Neuerungen der installierten Version, ältere Versionen lassen sich aufklappen.
- Optimierungen → **Admin-Menü anpassen** (für alle Benutzer):
  - Reihenfolge der linken Seitenleiste per Drag & Drop oder mit Pfeil-Buttons (Tastatur) ändern.
  - Menüpunkte umbenennen oder ausblenden. Zähler wie verfügbare Updates bleiben erhalten.
  - „Menü reduzieren“ entfernen.
  - Button **„Alles anzeigen“** unten in der Seitenleiste blendet ausgeblendete Menüpunkte vorübergehend ein.
  - Neue Menüpunkte (z. B. nach der Installation eines Plugins) erscheinen automatisch an ihrer üblichen Stelle.
  - Button zum Zurücksetzen auf den Standard.

### Geändert
- Das Plugin hat keinen eigenen Hauptmenüpunkt mehr. Es liegt jetzt unter **Einstellungen → MB All-In-One**; die bisherigen Untermenüpunkte entfallen (Modul-Einstellungen über die Karten in der Übersicht).

## [1.3.0] – 2026-10-02

### Neu
- Modulübersicht: Suchfeld für Module. Durchsucht Namen, Beschreibungen und enthaltene Funktionen (z. B. „Emojis“ findet „Optimierungen“), Umlaute egal, Escape leert die Suche, Screenreader hören die Trefferzahl.
- Optimierungen → **404-Seiten auf die Startseite umleiten** (301, standardmäßig aus). Fehlende Dateien (Bilder, CSS, JS, PDF …), Admin, REST-API und Feeds sind ausgenommen; Schutz vor Endlosschleifen.
- Optimierungen → **Status der Suchmaschinensichtbarkeit** (standardmäßig an): roter Hinweis „Suchmaschinen blockiert“ in der Werkzeugleiste, solange unter Einstellungen → Lesen das Indexieren unterbunden wird. Admins gelangen per Klick direkt zur Einstellung.

### Geändert
- Die Tab-Navigation auf den Plugin-Seiten wurde entfernt. Unterseiten haben einen Link „Alle Module“, die Übersicht einen Link zu den Einstellungen.

## [1.2.1] – 2026-10-02

### Behoben (gefunden beim Test auf WordPress 7.1.2)
- SEO-Box: Zeichenzähler und Live-Vorschau funktionierten nicht, und das Label „SEO-Titel“ zeigte ins Leere. Ursache: WordPress vergibt der Box-Überschrift die ID `<box-id>-title`, die mit dem Feld `mbaio-seo-title` kollidierte. Die Box hat jetzt die ID `mbaio_seo_metabox`. Hinweis: Wer die Box über „Ansicht anpassen“ ausgeblendet oder verschoben hatte, muss das einmal neu einstellen.
- Emojis deaktivieren: Im Admin-Bereich wurde das Emoji-Skript weiterhin geladen (WordPress 7 nutzt andere Hooks). Jetzt werden alle Emoji-Funktionen von WordPress entfernt, egal an welchem Hook.
- Kommentare deaktivieren: Die Box „Kommentare“ erschien im Editor noch bei veröffentlichten Beiträgen mit vorhandenen Kommentaren.
- llms.txt/llms-full.txt: Browser zeigten nach Änderungen bis zu einer Stunde lang eine veraltete Fassung. Jetzt wird bei jedem Abruf geprüft, ob es eine neue Fassung gibt (ETag).

## [1.2.0] – 2026-10-02

### Neu
- Modul **Optimierungen** (standardmäßig aus; nach dem Einschalten sind alle vier Funktionen an und einzeln schaltbar):
  - Kommentare vollständig deaktivieren: Kommentare/Pingbacks geschlossen, vorhandene ausgeblendet (nicht gelöscht), Menüpunkt „Kommentare“ und „Einstellungen → Diskussion“ entfernt, Kommentar-Feeds, REST- und XML-RPC-Schnittstellen abgeschaltet, Symbol in der Werkzeugleiste entfernt.
  - Gravatar deaktivieren: lokales Standardbild, keine Verbindung zu gravatar.com.
  - WordPress-Emojis deaktivieren: kein Emoji-Skript/-CSS, keine Verbindung zu s.w.org.
  - Inhalte duplizieren: Link „Duplizieren“ in den Listen, Mehrfachaktion und Link im Veröffentlichen-Kasten. Kopie als Entwurf inkl. Elementor-Layout, Beitragsbild, Taxonomien und SEO-Angaben.

### Geändert
- Neues, einheitliches Design für Dashboard und alle Modulseiten (Akzentfarbe #F7C508, abgerundete Karten, Navigation zwischen den Bereichen). Die SEO-Box im Editor wurde angeglichen.
- Gemeinsame UI-Bausteine (`Admin_Ui`) für künftige Module.

## [1.1.0] – 2026-10-02

### Neu
- Modul **Classic Editor** (standardmäßig aus):
  - Deaktiviert den Block-Editor (Gutenberg) für alle Inhaltstypen, solange das Modul eingeschaltet ist.
  - Option „Klassische Widgets verwenden“ (Standard: an).
  - Option „CSS des Block-Editors im Frontend nicht laden“ (Standard: aus).
  - Hinweis, wenn zusätzlich das Plugin „Classic Editor“, „Disable Gutenberg“ oder „Classic Widgets“ aktiv ist.

## [1.0.0] – 2026-10-02

### Neu
- Modularer Kern mit Dashboard (MediaBees → Module): Module einzeln ein- und ausschalten.
- Allgemeine Einstellungen: „Daten beim Deinstallieren löschen“ (Standard: an).
- `uninstall.php`: entfernt Einstellungen und SEO-Daten (auch Multisite), wenn die Einstellung aktiv ist.
- Modul **SEO**:
  - SEO-Titel, Meta-Description, bis zu 5 Fokus-Keywords pro Seite/Beitrag (Classic Editor).
  - Google-Vorschau und Zeichenzähler.
  - Fokus-Keyword-Analyse (Titel, Beschreibung, URL, erster Absatz, Zwischenüberschriften, Keyword-Dichte, Bild-Alt-Texte, Textlänge, doppelte Haupt-Keywords). Funktioniert auch mit Elementor-Seiten.
  - Canonical-URL, noindex und nofollow pro Seite; noindex-Seiten werden aus der WordPress-Sitemap entfernt.
  - Automatischer Titel „Seitentitel | Seitenname“, automatische Beschreibung aus Auszug bzw. Text.
  - `/llms.txt` und `/llms-full.txt` dynamisch erzeugt und zwischengespeichert.
  - Spalte „SEO“ in den Listen von Seiten und Beiträgen.
  - Erkennung anderer SEO-Plugins (Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework, Slim SEO, Squirrly): Ausgabe pausiert automatisch.
  - Kompatibel mit Hello Elementor: dessen eigene Meta-Description wird abgeschaltet, damit sie nicht doppelt erscheint.
