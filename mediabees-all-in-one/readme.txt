=== MB All-In-One ===
Contributors: mediabees
Tags: seo, llms.txt, meta description, elementor
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.77.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modulares Plugin von MediaBees. Module lassen sich im Dashboard einzeln ein- und ausschalten.

== Description ==

= Module =

* **SEO** – SEO-Titel, Meta-Description, Fokus-Keywords mit Analyse und Google-Vorschau, Canonical-URL, noindex/nofollow, Social-Media-Vorschau (Open Graph), Firmenangaben für Google (Organization/LocalBusiness mit Öffnungszeiten), Verifizierung für Google, Bing und Pinterest, llms.txt und llms-full.txt, Steuerung von Archiven und Sonderseiten (Kategorien, Schlagwörter, Autoren, Datum, Anhangseiten, Elementor-Vorlagen), SEO-Übersicht zum Bearbeiten aller Titel und Beschreibungen in einer Tabelle; Übernahme der SEO-Daten, Firmenangaben, Verifizierung und Weiterleitungen aus Yoast SEO und Rank Math.
* **Weiterleitungen** – Weiterleitungs-Manager (301, 302, 410) mit 404-Protokoll und CSV-Import/-Export für Relaunches.
* **Smooth Scroll** – weiches Scrollen mit Mausrad, Touchpad, Tastatur und Ankerlinks (Lenis, lokal mitgeliefert).
* **Back to Top** – runder Button nach oben mit Scroll-Fortschritt im Rahmen, Icons, Farben, Größe, Position und Responsive-Optionen.
* **SMTP** – eigener Absender, Versand über einen SMTP-Server (Passwort verschlüsselt), Test-E-Mail und Versandprotokoll.
* **Stammdateien** – robots.txt im Backend bearbeiten (virtuell, ohne Dateien auf dem Server), KI-Crawler-Regeln (KI-Training sperren).
* **Lauftext** – Hinweisleiste bzw. Laufband oben auf der Website: mehrere Texte mit Zeitplan und Link, Farben und Schrift automatisch von der Website, Schnellschalter in der Admin-Leiste, Shortcode [mediabees_lauftext]. Auch Redakteure können Texte pflegen (über die Admin-Leiste).
* **Spamschutz** – schützt alle Elementor-Pro-Formulare unsichtbar vor Spam (Honigtopf, Browser-Nachweis, Mindestzeit, Link-Begrenzung, Sperrwörter, fremde Schriftzeichen, Sendebremse) – ohne Captcha, ohne externe Dienste; Spam-Protokoll mit „Zustellen“.
* **Connector** – verbindet die Website mit dem MediaBees Cockpit: automatische Registrierung, stündlicher Heartbeat, täglicher Bericht (Zustand, Updates, SEO, Backups), REST-Endpunkte für Live-Status, SEO-Tools, Search Console und WPvivid, Ein-Klick-Login aus dem Cockpit; Diagnose-Seite mit Protokoll. Übernimmt eine bestehende Verbindung des Einzel-Plugins „MediaBees Connector“.
* **Medien** – Ordner und Unterordner in der Mediathek (Raster, Liste und Auswahlfenster von Elementor/Block-Editor) mit Drag & Drop und Übernahme aus FileBird, Real Media Library, HappyFiles, WP Media Folder und Folders; Bildoptimierung beim Hochladen (WebP statt JPG/PNG, Maximalgröße, Kameradaten/GPS entfernen); Datei ersetzen bei gleicher Adresse; unendliches Scrollen in der Rasteransicht; Ordner als ZIP herunterladen; SVG-Upload für ausgewählte Rollen mit Sicherheitsprüfung; Medien-Prüfung findet ungenutzte Dateien und löscht sie gezielt.
* **Datenbank** – räumt auf: alte Revisionen (die neuesten je Seite bleiben, Zahl einstellbar), automatische Entwürfe, Papierkorb, Spam- und gelöschte Kommentare, abgelaufene Transients, verwaiste Felder und Zuordnungen, oEmbed-Zwischenspeicher; Revisionen begrenzen, Tabellen optimieren, Übersicht über Größe und automatisch geladene Optionen; optional wöchentlich automatisch. Nur MediaBees.
* **Code Snippets** – eigener HTML-, JavaScript- und CSS-Code im Kopfbereich, am Anfang oder am Ende des Body; global, nur auf der Startseite, auf ausgewählten oder auf allen außer ausgewählten Seiten; Code-Editor mit Farbhervorhebung, Reihenfolge, einzeln an- und ausschaltbar.
* **Statistik** – Seitenaufrufe und Besucher ohne Cookies und ohne externe Dienste (keine IP-Adressen gespeichert): Verlauf, meistbesuchte Seiten, Herkunft, Geräte, Zeiträume, CSV-Export, Kachel auf dem WordPress-Dashboard, Shortcode für die Datenschutzerklärung und Übernahme alter Zahlen aus WP Statistics, Burst Statistics und Independent Analytics; sichtbar für Administratoren und Redakteure.
* **Barrierefreiheit** – Widget für Besucher ohne Cookies und externe Dienste: Schriftgröße, Zeilen- und Zeichenabstand, lesbare Schrift, Kontrast-Modi (hoch, dunkel, hell, Graustufen, umgekehrt), Links und Überschriften hervorheben, Lesehilfe, Lesemaske, großer Mauszeiger, Seitenübersicht, Animationen stoppen, Bilder ausblenden; Button-Farbe, -Größe und -Position einstellbar.
* **Link-Prüfung** – findet defekte interne Links und fehlende Bilder in Seiten, Beiträgen, Elementor-Inhalten und -Vorlagen sowie Menüs; wöchentlich nachts automatisch oder per „Jetzt prüfen“, Kachel auf dem Dashboard, „Weiterleitung anlegen“ und „Ausblenden“; nur für Administratoren.
* **Aktivitätsprotokoll** – wer hat wann was gemacht: Anmeldungen (auch fehlgeschlagene), Inhalte und Elementor-Vorlagen, Medien, Plugins, Themes, WordPress-Updates, Benutzer und Einstellungen; Filter nach Benutzer, Bereich und Zeitraum, CSV-Export, Aufbewahrung 30–365 Tage, IP-Adressen gekürzt; nur für Administratoren.
* **Sicherheit** – Login-Schutz (Sperre nach zu vielen Fehlversuchen, einstellbar, mit Freigabeliste und Protokoll), Security-Header mit Prüfung und nginx-Block, XML-RPC, Feeds und Einbettungen abschalten, WordPress-Version verstecken, eigene Login-Adresse statt /wp-login.php (mit Notbremse über die wp-config.php), Kurzadresse /admin zur Anmeldung, Benutzernamen verbergen (Autorenarchive, REST-Benutzerliste, Benutzer-Sitemap).
* **Optimierungen** – Block-Editor (Gutenberg) deaktivieren (optional klassische Widgets, ohne Block-CSS im Frontend), Admin-Menü per Drag & Drop anpassen, Admin-Bar aufräumen, Kommentare komplett deaktivieren, Gravatar und WordPress-Emojis abschalten, jQuery Migrate im Frontend weglassen, Inhalte duplizieren, Hinweis bei blockierten Suchmaschinen, Admin-Fußzeile ausblenden, Website-Logo auf der Anmeldeseite, Dashboard-Widgets ausblenden, Systemübersicht im Dashboard, Spalte „Letzte Anmeldung“ in der Benutzerliste, Menüs duplizieren (jeweils einzeln schaltbar).

= Kompatibilität =

* Elementor, Elementor Pro und Hello Elementor. Das Plugin verändert keine Dateien oder Einstellungen dieser Produkte und nutzt nur offizielle WordPress-Schnittstellen.
* Classic Editor (die SEO-Box funktioniert auch im Block-Editor).

== Installation ==

1. ZIP unter Plugins → Installieren → Plugin hochladen hochladen.
2. Aktivieren.
3. Unter Einstellungen → MB All-In-One die gewünschten Module in der Leiste links einschalten.
4. Updates kommen danach automatisch aus GitHub (Releases von MediaBees-Webdesign/MediaBees-All-In-One); „Nach Updates suchen“ in der Plugin-Liste fragt sofort nach.

= Update =

Neue ZIP genauso hochladen und „Aktuelle Version durch hochgeladene Version ersetzen“ wählen. Einstellungen und Daten bleiben erhalten.

== Credits ==

* Lenis von darkroom.engineering – MIT-Lizenz (modules/smooth-scroll/assets/LICENSE-lenis.txt), https://github.com/darkroomengineering/lenis

== Changelog ==

= 1.77.0 =
* Connector: „Backup jetzt starten“ – das Cockpit startet ein WPvivid-Backup (Dateien + Datenbank) sofort, nur auf den Speicher „MediaBees Storage Box“, mit WPvivids neuer Backup-Engine, ohne WPvivids Admin-Oberfläche. Optional schaltet es den Zeitplan wöchentlich ein. GET liefert Zeitplan und Stand des letzten Backups. Baut auf 1.76.1 auf.

= 1.76.1 =
* SEO: Die automatisch erzeugte Meta-Description lässt Sätze mit E-Mail-Adressen weg (vorher stand die Adresse unverschleiert im Quelltext).

= 1.76.0 =
* Optimierungen: neue „Wartungsseite bei Updates“ – deutsche Seite im Design der Anmeldeseite statt der englischen Meldung „Briefly unavailable for scheduled maintenance“ (Datei wp-content/maintenance.php, standardmäßig an).

= 1.75.0 =
* Dashboard: neue Zeilen „404-Seite“ (eigene 404-Vorlage im Elementor Theme Builder) und „SSL-Zertifikat“ (gültig, läuft bald ab, abgelaufen). Go-Live-Checkliste: neuer Punkt „Eigene 404-Seite angelegt (Elementor)“.
* Spamschutz: „E-Mail-Adressen verschleiern“ – E-Mail-Adressen und E-Mail-Links im Seiteninhalt sind im Quelltext unkenntlich, für Besucher unverändert. Mit diesem Update einmalig auf allen Websites eingeschaltet.
* Datenschutz: Sammel-Shortcode [mb_datenschutz] für alle Abschnitte der eingeschalteten Module. Die einzelnen Shortcodes funktionieren weiter.
* Connector 1.12.0 (Cockpit erkennt den WebDAV-Weg aus 1.74.0).
= 1.75.1 =
* Connector: „Backup jetzt starten“ nutzt jetzt WPvivids neue Backup-Engine. In 1.75.0 brach das Backup auf Seiten mit aktuellem WPvivid sofort ab.

= 1.75.0 =
* Connector: neuer Endpunkt „backup-start“ – das Cockpit startet ein WPvivid-Backup (Dateien + Datenbank) sofort, nur auf den Speicher „MediaBees Storage Box“, ohne WPvivids Admin-Oberfläche. Optional schaltet es dabei den Zeitplan wöchentlich ein. GET liefert Zeitplan und Stand des letzten Backups.

= 1.74.0 =
* Connector: Backup-Ziel mit automatischem Port-Test. Ist der SFTP-Port zur Storage Box beim Hoster gesperrt (z. B. IONOS), wird automatisch WebDAV (Port 443) eingerichtet, sofern WPvivid Pro aktiv ist; sonst kommt die Meldung „braucht WPvivid Pro“.

= 1.73.1 =
* SEO: Eigene Inhaltstypen lassen sich jetzt auch für die llms.txt auswählen.

= 1.73.0 =
* SEO: auch für eigene Inhaltstypen (z. B. aus ACF, CPT UI, WooCommerce-Produkte) – SEO-Box, Spalte in der Liste, SEO-Übersicht und Ausgabe im Frontend.

= 1.72.0 =
* Connector: Ein-Klick-Login aus dem Cockpit (Einmal-Link, 60 Sekunden, nur für „mediabees“, im Aktivitätsprotokoll), Bremse gegen falsche Tokens (20 Fehlversuche → 15 Minuten gesperrt).

= 1.71.2 =
* Bei einer Neuinstallation ist jetzt auch das Modul SEO aus – kein Modul startet mehr von selbst. Bestehende Websites bleiben unverändert.

= 1.71.1 =
* Connector: Fehler aus WPvivid beim Einrichten des Backup-Speichers werden abgefangen – der Connector bleibt an.

= 1.71.0 =
* Connector: neuer Endpunkt „backup-remote“ – das Cockpit richtet den SFTP-Speicher (Hetzner Storage Box) in WPvivid ein und schickt die geplanten Sicherungen dorthin.

= 1.70.0 =
* „Update-Mails abschalten“ ist jetzt standardmäßig an und wird beim Update einmalig auf allen Websites eingeschaltet.

= 1.69.0 =
* Dashboard: neue Zeilen „Debug-Modus“ (Fehleranzeige für Besucher, öffentliche oder große debug.log, Knopf „debug.log löschen“) und „Inaktive Plugins“. Optimierungen: „Update-Mails abschalten“ (Fehler werden weiter gemeldet).

= 1.68.0 =
* Mindestversion wieder PHP 8.0 (bisher 8.2). Neue Zeile „PHP-Version“ im Dashboard: rot ohne Sicherheitsupdates, gelb 90 Tage vor deren Ende.

= 1.67.0 =
* Modernes Login-Design ist jetzt standardmäßig an und wird beim Update einmalig auf allen Websites eingeschaltet (Modul Optimierungen bleibt, wie es ist).

= 1.66.1 =
* Stammdateien: nur noch eine Ansicht der robots.txt – „Aktuelle robots.txt“ (inkl. KI-Regeln) oder der Editor mit dem angehängten KI-Block darunter. Vorschau in der KI-Karte entfernt.

= 1.66.0 =
* Stammdateien: neue Karte „KI-Crawler“ – KI-Regeln für die robots.txt (Content Signals, Trainings-Bots sperren), drei Voreinstellungen, Vorschau. Neue Prüfung „KI-Crawler“ im Dashboard und in der Go-Live-Checkliste. Im MediaBees-Standard enthalten.

= 1.65.0 =
* Neue Prüfung „Datenschutzerklärung vollständig“ im Dashboard und beim Go-Live-Punkt „Datenschutzerklärung“: Hinweis, wenn Statistik oder Barrierefreiheit an sind, ihr Abschnitt in der Datenschutzerklärung aber fehlt.

= 1.64.1 =
* Barrierefreiheit: Abschnitt für die Datenschutzerklärung per Shortcode `[mb_datenschutz_barrierefreiheit]` (leer, wenn das Modul aus ist).

= 1.64.0 =
* Statistik: Abschnitt für die Datenschutzerklärung per Shortcode `[mb_datenschutz_statistik]` (leer, wenn das Modul aus ist). Text ergänzt (Hoster, Widerspruchsrecht), Geräteart wird jetzt auf dem Server erkannt statt im Browser.

= 1.63.0 =
* Neue Prüfungen im Dashboard und in der Go-Live-Checkliste: Social-Media-Standardbild (mind. 1200 × 630) und Logo für Google (mind. 112 × 112). JPG-Kopie für WebP-Vorschaubilder beim Teilen. Connector liefert den Zustand der Website ans Cockpit (`site_state`).

= 1.62.4 =
* Anmeldeseite: „Passwort vergessen?“ steht unter dem Passwortfeld (Tab springt vom Benutzernamen direkt ins Passwortfeld).
* Einheitliche, neutrale Plugin-Beschreibung (nennt keine einzelnen Module mehr).

= 1.62.3 =
* Dashboard-Karte: Besucher groß für die letzten 7 Tage, klein für die letzten 30 Tage.

= 1.62.2 =
* Updates: MediaBees-Logo auf der Seite „Aktualisierungen“, Kompatibilität mit WordPress 7.1.x wird als getestet angezeigt.

= 1.62.1 =
* Connector: Schlüssel nur noch im Header X-MBC-Token, nicht mehr als Parameter in der Adresse.

= 1.62.0 =
* Sicherheit: neuer Schalter „Header auch über die .htaccess setzen“ – Security-Header kommen damit auch bei Cache-Plugins wie WP Fastest Cache an (mit Sicherung und automatischem Zurücksetzen bei Serverfehlern).

= 1.61.2 =
* Modul-Leiste: „Übersicht“ heißt „Dashboard“ und steht fest über der Go-Live-Checkliste; Modulsuche entfernt.

= 1.61.1 =
* Modernes Login-Design: ohne Begrüßung nach Tageszeit und ohne Untertitel – direkt Logo und Formular.

= 1.61.0 =
* Optimierungen: neues „Modernes Login-Design“ – helle Karte mit Logo, großen Feldern und Knopf in der Markenfarbe (automatisch Elementor-Primärfarbe oder eigene Farbe). Standardmäßig aus, im MediaBees-Standard an.

= 1.60.0 =
* Neue Übersicht: Zustand der Website auf einen Blick (Probleme, Hinweise, 23 Prüfpunkte, Go-Live-Fortschritt, Besucher), rote Zahl in der Leiste. Checkliste: neuer Punkt „SEO-Daten für alle Seiten“ mit automatischer Prüfung. SEO: „Mittel“ statt „Verbesserungswürdig“. Spamschutz: neuer Standard-Sperrsatz gegen Anfrage-Spam.

= 1.59.0 =
* Neues Modul „Datenbank“: aufräumen (Revisionen, Entwürfe, Papierkorb, Spam, Transients, verwaiste Daten, oEmbed), Revisionen begrenzen (Standard 10, einstellbar), Tabellen optimieren. Nur MediaBees, standardmäßig aus.

= 1.58.0 =
* Medien: neue Medien-Prüfung findet Dateien, die nirgends verwendet werden (Elementor, Inhalte, Beitragsbilder, Menüs, Logo, SEO, ACF u. a.), und löscht sie gezielt. Nur MediaBees, standardmäßig aus.

= 1.57.0 =
* Dashboard-Karte: Datum und Uhrzeit, Zeile „Auf einen Blick“ (Seiten, Beiträge, Medien; für Administratoren auch Benutzer und Plugins mit Updates) und Schutz-Zeile (Spam und Anmeldeversuche der letzten 7 Tage). Logo verlinkt auf mediabees.de.

= 1.56.0 =
* Statistik: Zahlen aus WP Statistics, Burst Statistics und Independent Analytics übernehmen (auch wenn das Plugin schon gelöscht ist). Nur Tage vor der eigenen Zählung, höchstens 25 Monate, Hinweis in der Auswertung.

= 1.55.2 =
* Dashboard-Karte: neutraler Kontakt-Text ohne Hinweis auf eine Betreuung der Website.

= 1.55.1 =
* Fehlerbehebung: Module werden während eines Updates nicht mehr fälschlich abgeschaltet; „Optimierungen“ schaltet sich nach dem Update auf 1.55.0 automatisch wieder ein.

= 1.55.0 =
* Neue MediaBees-Karte im Dashboard: Begrüßung, Kontaktdaten und Bürozeiten, dazu Besucher, Link-Prüfung, letztes Backup (WPvivid) und Systemangaben.
* Die Einzel-Widgets Systemübersicht, Statistik und Link-Prüfung entfallen.

= 1.54.0 =
* Go-Live-Checkliste: Kategorien, drei neue Punkte (Statistik, Connector, Sicherheits-Module), zwei Punkte entfernt, grünes Symbol, wenn alles erledigt ist.
* MediaBees-Standard: schaltet zusätzlich Back to Top, Smooth Scroll und weitere Optimierungen und Medien-Funktionen ein.
* Neue Standardwerte: MediaBees-Reihenfolge im Admin-Menü, ausgeblendete Dashboard-Widgets, Smooth Scroll lerp 0,2, SVG-Upload nur für Administratoren.

= 1.53.0 =
* Neu: Modul „Semantik“ (SEO & Inhalte, standardmäßig aus) – prüft die Überschriften aller Seiten (genau eine H1, keine übersprungenen Ebenen, keine leeren Überschriften u. a.), mit Gliederung pro Seite, Header & Footer gesammelt, rote Zahl in der Leiste, Zeile im SEO-Kasten und Hinweis in der Go-Live-Checkliste.

= 1.52.0 =
* Neu: Link-Prüfung prüft Telefon- und E-Mail-Links (Format, „(0)“, fehlendes tel:/mailto:, Text passt nicht zum Link) und findet Nummern und Adressen, die im Text stehen, aber nicht verlinkt sind.
* Geändert: Go-Live-Punkt „E-Mail-Adressen und Telefonnummer checken und verlinken“ heißt jetzt „Alle Links überprüft“, mit Hinweis aus der Link-Prüfung.

= 1.51.0 =
* Neu: Go-Live-Checkliste in der Modul-Leiste über „Einstellungen“ – 19 Standardpunkte zum Abhaken, eigene Punkte, Standardpunkte pro Seite ausblendbar, automatische Hinweise bei 13 Punkten.

= 1.50.0 =
* Sicherheit: „Benutzernamen verbergen“ ließ sich über Großbuchstaben in der REST-Adresse umgehen – behoben.
* Sicherheit: Agentur-Sperre lückenlos – Deaktivieren über REST, Ändern geschützter Optionen über options.php und Ersetzen per ZIP-Upload sind für andere Administratoren gesperrt.
* Sicherheit: IP-Erkennung hinter Proxys wertet zuerst X-Forwarded-For aus.
* Sicherheit: Medienordner – Autoren verschieben und laden nur eigene Dateien.
* Sicherheit: Updates nur noch mit Prüfsumme von GitHub.
* Verbessert: Statistik begrenzt andere Websites auf 100 pro Tag, Link-Prüfung nur auf Standard-Ports, Spam-Nachweis 6 statt 48 Stunden gültig, llms-full.txt wird im Hintergrund erzeugt, Sicherheits- und Spamschutz schalten sich nicht mehr wegen einzelner Fehler ab.

= 1.49.1 =
* Behoben: Auswahllisten im Plugin waren beim Überfahren mit der Maus und im Fokus unlesbar (dunkle Schrift auf dunklem Grund).

= 1.49.0 =
* Entfernt: eingebaute Anleitung; Modul Firmendaten (Angaben wandern zurück in die Firmenangaben des SEO-Moduls).

= 1.48.0 =
* Neu: Knopf „MediaBees-Standard anwenden“ unter Einstellungen; Back to Top mit eigenem Icon aus der Mediathek; Back to Top und Barrierefreiheit nutzen automatisch die Elementor-Primärfarbe.

= 1.47.0 =
* Neu: Medien – Ordner als ZIP herunterladen (mit Unterordnern, Originaldateien).

= 1.46.0 =
* Neu: Menüs duplizieren unter Design → Menüs.

= 1.45.0 =
* Neu: unendliches Scrollen in der Mediathek, Dashboard-Widgets ausblenden, Systemübersicht im Dashboard (nur MediaBees), Spalte „Letzte Anmeldung“, Benutzernamen verbergen.

= 1.44.1 =
* Korrekturen: Spamschutz-Lücke geschlossen, Connector meldet Plugin-Updates mit Namen und Version, Statistik zählt auch mit WP Rocket „JavaScript verzögern“, Link-Prüfung, SEO-Übersicht (Cache), Aktivitätsprotokoll und Kleinigkeiten.

= 1.44.0 =
* Neu: Modul Firmendaten – Kontaktdaten, Öffnungszeiten und Profile zentral pflegen und per Elementor-Tag oder Shortcode überall einsetzen.

= 1.43.0 =
* Neu: Agentur-Sperre – gibt es ein Administratorkonto „mediabees“, sieht und ändert nur dieses das Plugin. Andere Administratoren können es nicht mehr deaktivieren oder löschen.

= 1.42.0 =
* Spamschutz: Sperrwörter und Sätze werden unabhängig von Satzzeichen erkannt, unsichtbare Zeichen tricksen die Liste nicht mehr aus.

= 1.41.3 =
* Plugin-Liste: Link „Einstellungen“ statt „Module“.

= 1.41.2 =
* Updates: Nach einem Update wird die installierte Version nicht mehr kurz weiter als verfügbar gemeldet.

= 1.41.1 =
* SEO: empfohlene Länge der Meta-Description einheitlich 120–160 Zeichen; Konflikt-Hinweis mit neuem Namen.

= 1.41.0 =
* Neu: Updates über GitHub (Repository MediaBees-Webdesign/MediaBees-All-In-One) mit Prüfsummen- und Aufbau-Prüfung; „Nach Updates suchen“ in der Plugin-Liste; Karte „Updates“ in den Einstellungen.

= 1.40.1 =
* Spamschutz: Sendebremse zählt hinter Cloudflare/Proxy nach der echten Besucher-IP.
* Aktivitätsprotokoll: Fehlanmeldungen speichern nur noch Namen bestehender Konten; alte Einträge werden bereinigt.
* Code Snippets: im Export enthalten (Import ausgeschaltet, ohne Seitenauswahl); neue Snippets starten ausgeschaltet.

= 1.40.0 =
* Neu: eingebaute Anleitung für das Team (Einführung und ein Abschnitt pro Modul) mit Suche; Knopf „Anleitung“ auf jeder Plugin-Seite.

= 1.39.0 =
* Neues Modul „Aktivitätsprotokoll“.
* Sicherheitsnetz: Stürzt ein Modul ab, wird nur dieses ausgeschaltet (Hinweis mit „Wieder einschalten“); Notschalter MBAIO_DISABLE_MODULES in der wp-config.php.
* SEO: Angaben für den Wechsel zu Yoast SEO oder Rank Math vorbereiten.

= 1.38.0 =
* Optimierungen: neue Karte „Ladezeit im Frontend“ mit dem neuen Schalter „jQuery Migrate nicht laden“ (Standard: aus) und dem Emoji-Schalter.

= 1.37.0 =
* SEO-Analyse: Prüfung „Keyword in der URL“ ist nur noch ein Hinweis ohne Einfluss auf die Bewertung, gilt nicht für die Startseite und vergleicht locker (wichtige Wörter genügen, ü = ue, Füllwörter zählen nicht). Bei veröffentlichten Seiten Hinweis auf eine Weiterleitung, bei neuen ein Vorschlag für die Titelform.
* Modul-Leiste: Nach dem Einschalten eines Moduls auf seiner eigenen Seite wird die Seite immer frisch geladen.

= 1.36.0 =
* SEO: Archive und Sonderseiten steuern – Kategorien, Schlagwörter, Datums- und Autorenarchive, Anhangseiten sowie Elementor-Vorlagen und -Landingpages in Google zeigen oder nicht (inkl. Sitemap). Autorenarchive lassen sich abschalten, Anhangseiten auf die Datei weiterleiten.
* SEO: neue „SEO-Übersicht“ – alle Seiten und Beiträge in einer Tabelle, SEO-Titel, Beschreibung und Fokus-Keyword direkt bearbeiten (speichert sofort), mit Zeichenzähler, Suche und Filtern.

= 1.35.0 =
* Mindestens PHP 8.2 erforderlich (bisher 8.0).

= 1.34.1 =
* Plugin-Name in der Plugin-Übersicht: „MB All-In-One“.

= 1.34.0 =
* Weiterleitungen: „404-Seiten auf die Startseite umleiten“ entfernt – nicht gefundene Seiten zeigen wieder die normale 404-Seite.

= 1.33.1 =
* SEO-Box heißt nur noch „SEO“; Connector zeigt nach dem Verbinden keine technischen Angaben mehr.

= 1.33.0 =
* SEO-Übernahme: jetzt auch allgemeine Einstellungen aus Yoast SEO und Rank Math (Firmenangaben, Verifizierung, Standard-Bild, Trennzeichen).

= 1.32.0 =
* SEO: Übernahme aus Yoast SEO und Rank Math (Titel, Beschreibung, Keywords, Canonical, noindex/nofollow, Social Media, Weiterleitungen).

= 1.31.0 =
* Optimierungen: Fußzeile im Admin-Bereich ausblenden („Danke für dein Vertrauen in WordPress“ und Versionsnummer).

= 1.30.2 =
* Modul-Leiste ohne Logo-Zeile; sie bleibt jetzt auch ganz unten auf langen Seiten fest stehen.

= 1.30.1 =
* Versionsnummer jetzt am Button „Patchnotes“; Einstellungen nutzen die volle Breite.

= 1.30.0 =
* Neue Oberfläche: Modul-Leiste links (Gruppen, Suche, Schalter, Zahl/Warnpunkt), Übersicht mit Hinweisen, weicher Seitenwechsel.

= 1.29.1 =
* Link-Prüfung: keine Zahl mehr am Menüpunkt; „Mit Elementor bearbeiten“ öffnet in neuem Tab.
* Plugin-Name in der Plugin-Übersicht: „MediaBees All-In-One“.

= 1.29.0 =
* Neues Modul „Link-Prüfung“: defekte interne Links und fehlende Bilder finden (auch Elementor und Menüs), wöchentlich automatisch, mit Hinweis im Dashboard.

= 1.28.1 =
* Medien: „Neue Datei hochladen“ in den Datei-Details öffnet jetzt im gleichen Tab.

= 1.28.0 =
* Medien: neue Funktion „Datei ersetzen“ – Datei in der Mediathek gegen eine neue Fassung vom gleichen Typ austauschen, Adresse bleibt gleich (standardmäßig aus).

= 1.27.0 =
* Sicherheit: Security-Header (nosniff, Referrer-Policy, X-Frame-Options, Permissions-Policy, CSP-Grundschutz, HSTS, X-Powered-By entfernen) mit Header-Prüfung und nginx-Block.

= 1.26.0 =
* Sicherheit: neuer Login-Schutz (Sperre nach zu vielen Fehlversuchen, Freigabeliste, Protokoll).
* Modul „Medienordner“ heißt jetzt „Medien“: neu mit Bildoptimierung beim Hochladen (WebP, Maximalgröße, Kameradaten entfernen) und SVG-Upload mit Sicherheitsprüfung.

= 1.25.1 =
* Admin-Menü: Trennlinien reichen jetzt bis an den linken und rechten Rand.

= 1.25.0 =
* Neues Modul „Barrierefreiheit“: Widget für Besucher (Schrift, Kontrast, Lesehilfen, Animationen stoppen) ohne Cookies und externe Dienste.

= 1.24.2 =
* Admin-Menü: Abstand über und unter Trennlinien auf 5 px verringert.

= 1.24.1 =
* Optimierungen → Admin-Menü: eigene Trennlinien mit optionaler Überschrift; WordPress-Trenner werden als dünne Linie angezeigt.

= 1.24.0 =
* Neues Modul „Statistik“: Seitenaufrufe und Besucher ohne Cookies, Dashboard-Kachel und CSV-Export.

= 1.23.1 =
* Spamschutz: Skript lädt nur noch auf Seiten mit Elementor-Formular.

= 1.23.0 =
* Neues Modul „Code Snippets“: HTML, JavaScript und CSS im Kopfbereich oder am Anfang bzw. Ende der Seite.

= 1.22.0 =
* Neues Modul „Medienordner“: Ordner und Unterordner in der Mediathek, auch im Auswahlfenster von Elementor.

= 1.21.0 =
* Neues Modul „Connector“ (MediaBees Cockpit) – ersetzt das Einzel-Plugin „MediaBees Connector“.

= 1.20.0 =
* Optimierungen: „Admin-Bar aufräumen“ kann jetzt auch die Suche ausblenden.

= 1.19.0 =
* Dashboard: Modul-Schalter speichern sofort, „Einstellungen“ auch bei ausgeschalteten Modulen.

= 1.18.0 =
* Neues Modul „Spamschutz“ für Elementor-Pro-Formulare.

= 1.17.0 =
* Sicherheit: Kurzadresse /admin führt zur Anmeldeseite (auch zur eigenen Login-Adresse).

= 1.16.0 =
* Optimierungen: Website-Identität auf der Anmeldeseite (Website-Logo statt WordPress-Logo, Link zur Startseite).

= 1.15.1 =
* Hinweis „Suchmaschinen blockiert“ in der Werkzeugleiste im MediaBees-Gelb statt Rot.

= 1.15.0 =
* Sicherheit: Feeds abschalten (mit Weiterleitung auf die passende Seite) und Einbettungen (oEmbed) abschalten.

= 1.14.1 =
* Lauftext ohne eigenen Menüpunkt; Farbfelder in Lauftext und Back to Top mit direkt bearbeitbarem HEX-Code.

= 1.14.0 =
* Neues Modul „Lauftext“ (ersetzt das Einzel-Plugin „MediaBees Lauftext“, übernimmt Texte und Einstellungen automatisch).

= 1.13.1 =
* Dashboard: volle Breite, Modulsuche im (mitlaufenden) Kopfbereich, Hinweistexte entfernt.

= 1.13.0 =
* SEO: Social-Media-Vorschau (Open Graph) mit Titel, Beschreibung und Bild pro Seite, Standardbild und Live-Vorschau in der SEO-Box.
* SEO: Firmenangaben für Google (Organization/LocalBusiness) mit Adresse, Öffnungszeiten, Logo und Profilen.
* SEO: Verifizierungs-Tags für Google Search Console, Bing und Pinterest.
* Sicherheit: WordPress-Version verstecken und optional eigene Login-Adresse.

= 1.12.0 =
* Neues Modul „Stammdateien“: robots.txt im Backend bearbeiten, mit Vorlage, Prüfung und Hinweis auf vorhandene Dateien.

= 1.11.1 =
* Dashboard: kürzere Modulbeschreibungen (max. zwei Zeilen).

= 1.11.0 =
* Neues Modul „SMTP“: eigener Absender, SMTP-Versand mit verschlüsseltem Passwort, Test-E-Mail mit Server-Dialog, Versandprotokoll.

= 1.10.2 =
* Dashboard: kleinere Schalter, „Einstellungen“ im Stil von „Patchnotes“.

= 1.10.1 =
* Back to Top: Icon bleibt beim Hover sichtbar. Dashboard: aktive Module mit gelbem Icon auf leicht gelbem Hintergrund.

= 1.10.0 =
* Neues Modul „Back to Top“: Button nach oben mit Scroll-Fortschritt, 6 Pfeil-Stilen, Farben, Größe, Position und Ausblenden auf Tablet/Smartphone.

= 1.9.0 =
* Neues Modul „Smooth Scroll“ (Lenis): weiches Scrollen mit Mausrad, Touchpad, Tastatur und Ankerlinks.

= 1.8.0 =
* Modul „Classic Editor“ in „Optimierungen“ integriert (Einstellungen werden übernommen). Speichern-Button am Seitenende entfernt, „Alle Module“ ohne Unterstrich.

= 1.7.1 =
* Kopfbereich aller Plugin-Seiten bleibt beim Scrollen oben, mit Button „Einstellungen speichern“. Modul-Karten ohne gelben Balken und ohne Unterstrich am Link „Einstellungen“.

= 1.7.0 =
* Neues Modul „Weiterleitungen“: Weiterleitungs-Manager (301/302/410), 404-Protokoll, CSV-Import/-Export. „404-Seiten auf die Startseite umleiten“ ist aus „Optimierungen“ hierher umgezogen (Einstellung wird übernommen).

= 1.6.0 =
* Einstellungen exportieren/importieren, neues Modul „Sicherheit“ (XML-RPC abschalten), Logo verlinkt auf mediabees.de.

= 1.5.2 =
* Admin-Bar aufräumen: „Willkommen“ wird jetzt auch unter WordPress 7.1 entfernt.

= 1.5.1 =
* Admin-Bar aufräumen: „Willkommen“ wird jetzt zuverlässig entfernt, der Benutzername bleibt.

= 1.5.0 =
* Optimierungen: Admin-Bar aufräumen (WordPress-Logo, Aktualisierungen, Kommentare, „Neue Inhalte“, „Willkommen“, Hilfe-Tab).

= 1.4.2 =
* MediaBees-Logo im Kopfbereich aller Plugin-Seiten.

= 1.4.1 =
* „Alles anzeigen“ im Admin-Menü in derselben hellen Schriftfarbe wie die übrigen Menüpunkte.

= 1.4.0 =
* Darkmode für alle Plugin-Seiten, Menüpunkt jetzt unter Einstellungen → MB All-In-One, Patchnotes im Dashboard.
* Optimierungen: Admin-Menü anpassen (Reihenfolge per Drag & Drop, umbenennen, ausblenden, „Menü reduzieren“ entfernen, Button „Alles anzeigen“).

= 1.3.0 =
* Modulsuche auf der Übersichtsseite statt Tab-Navigation.
* Optimierungen: 404-Seiten auf die Startseite umleiten (301), Hinweis „Suchmaschinen blockiert“ in der Werkzeugleiste.

= 1.2.1 =
* Fehlerbehebungen nach dem Test auf einer echten WordPress-7.1-Installation (SEO-Box, Emojis im Admin, Kommentar-Box, llms.txt-Cache).

= 1.2.0 =
* Neues Modul „Optimierungen“: Kommentare deaktivieren, Gravatar deaktivieren, Emojis deaktivieren, Inhalte duplizieren.
* Neues Design für Dashboard und alle Modulseiten.

= 1.1.0 =
* Neues Modul „Classic Editor“: deaktiviert den Block-Editor (Gutenberg).

= 1.0.0 =
* Erste Version: Kern mit Modul-Dashboard, SEO-Modul, uninstall.php.
