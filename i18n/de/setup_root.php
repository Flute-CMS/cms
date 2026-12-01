<?php

return [
    'meta' => [
        'title' => 'Die Seite wird aus dem falschen Ordner geöffnet',
        'html_lang' => 'de',
    ],
    'lang' => [
        'label' => 'Sprache',
        'names' => [
            'en' => 'English',
            'ru' => 'Русский',
            'uk' => 'Українська',
            'de' => 'Deutsch',
            'es' => 'Español',
            'fr' => 'Français',
            'pl' => 'Polski',
            'pt' => 'Português',
            'cs' => 'Čeština',
            'ja' => '日本語',
            'zh' => '中文',
            'bg' => 'Български',
            'sv' => 'Svenska',
            'uz' => 'Oʻzbekcha',
            'br' => 'Português (BR)',
        ],
    ],
    'api' => [
        'exists' => ':label existiert bereits und wurde unverändert gelassen.',
        'no_dir' => 'Verzeichnis fehlt: :dir',
        'not_writable' => 'Keine Schreibberechtigung: :dir',
        'write_failed' => ':label konnte nicht geschrieben werden',
        'created' => ':label erstellt',
        'runtime_partial' => 'Einige Verzeichnisse sind fehlgeschlagen: :list',
        'runtime_detail' => 'erstellt: :created, repariert: :fixed',
        'runtime_ok_skip' => 'Alle Laufzeitverzeichnisse existieren bereits und sind beschreibbar',
        'runtime_created' => 'erstellt: :list',
        'runtime_perms' => 'Berechtigungen: :list',
        'no_fixes' => 'Keine Aktionen ausgewählt.',
        'unknown_fix' => 'Unbekannte Reparatur: :id',
        'not_implemented' => 'Nicht implementiert',
        'skip_suffix' => ' (übersprungen)',
        'ok_suffix' => ':id: ok',
        'skip_id' => ':id: übersprungen',
        'err_id' => ':id: Fehler',
    ],
    'ui' => [
        'h1' => 'Die Seite wird aus dem falschen Ordner geöffnet',
        'lead' => 'Der Webserver liefert das Projektverzeichnis aus. Er sollte den public-Ordner ausliefern.',
        'root_label' => 'Seitenstammverzeichnis',
        'now' => 'Der Server liefert jetzt aus',
        'copy' => 'Kopieren',
        'check_root_w' => 'Projektverzeichnis ist beschreibbar',
        'check_public_w' => 'public/ ist beschreibbar',
        'check_htaccess' => '.htaccess leitet an public/ weiter',
        'universal_btn' => 'Seite von hier aus starten',
        'universal_d' => 'Die Seite startet sofort, ohne Server-Einstellungen ändern zu müssen. Geschlossene Ordner bleiben geschlossen. public später als Seitenstammverzeichnis festzulegen ist trotzdem die bessere Option. Diese Seite bleibt unter ?flute_setup=1.',
        'universal_unsafe' => 'Dieser Server gibt Dateien aus dem storage-Ordner an jeden weiter, der danach fragt. Wenn die Seite von hier aus läuft, können Logs und Backups heruntergeladen werden. Lege den public-Ordner als Seitenstammverzeichnis fest.',
        'bridge_done' => 'Fertig. Seite wird geöffnet…',
        'bridge_no_app' => 'Die App ist nicht installiert: vendor oder public/index.php fehlt. Führe zuerst composer install aus.',
        'fix_btn' => 'Automatisch beheben',
        'fix_d' => 'Flute erstellt die fehlenden Dateien im Projektordner. Vorhandene Dateien werden nicht überschrieben.',
        'restart_d' => 'Stoppe den Server mit Strg+C und starte ihn erneut mit dem public-Ordner.',
        'check_again' => 'Erneut prüfen',
        'tools_title' => 'Hilfsdateien erstellen',
        'tools_sub' => 'Die Dateien werden im Projektordner abgelegt. Vorhandene Dateien werden nicht überschrieben, Server-Einstellungen nicht geändert.',
        'tools_none' => 'Nichts zu erstellen: Die Dateien existieren bereits oder der Ordner ist nicht beschreibbar.',
        'apply_selected' => 'Ausgewählte erstellen',
        'already' => 'existiert bereits',
        'no_perms' => 'kein Schreibzugriff',
        'select_one' => 'Wähle mindestens eine Datei aus.',
        'applying' => 'Wird ausgeführt…',
        'reloading' => 'Wird neu geladen…',
        'request_fail' => 'Die Anfrage ist fehlgeschlagen. Versuche es erneut.',
        'done' => 'Fertig.',
        'error' => 'Etwas ist schiefgelaufen.',
        'warn_htaccess' => 'Die .htaccess im Projektstamm verweist bereits auf public, aber der Server ignoriert sie. Aktiviere mod_rewrite und AllowOverride All oder lege public als Website-Stammverzeichnis fest.',
        'warn_ext' => 'PHP-Erweiterungen fehlen: :list. Aktiviere sie im Hosting-Panel oder in der php.ini.',
        'guide_over' => 'So änderst du das Website-Stammverzeichnis',
        'guide_change' => 'Anderer Server',
        'guide_pick' => 'Server auswählen',
        'guide_general' => 'Beliebiger Server',
        'g_open' => 'Öffne die Website-Einstellungen im Panel',
        'g_field' => 'Trage diesen Pfad in :field ein',
        'g_save' => 'Speichern und „Erneut prüfen“ drücken',
        'g_file' => 'Öffne die Server-Einstellungen',
        'g_code' => 'Lege den public-Ordner als Stammverzeichnis fest',
        'g_restart' => 'Starte den Server neu',
        'g_cli_stop' => 'Stoppe den Server mit Strg+C',
        'g_cli_run' => 'Starte ihn mit dem public-Ordner',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => '.htaccess im Projektstamm',
            'desc' => 'Für Apache und LiteSpeed: leitet Anfragen an public weiter',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'Für IIS: leitet Anfragen an public weiter',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'Adressregeln innerhalb von public',
        ],
        'runtime_dirs' => [
            'label' => 'Arbeitsordner',
            'desc' => 'storage und public/uploads, beschreibbar',
        ],
        'nginx_snippet' => [
            'label' => 'Beispiel für Nginx-Einstellungen',
            'desc' => 'Die Datei flute.nginx.conf.example. Sie wird nicht automatisch angewendet',
        ],
        'caddy_snippet' => [
            'label' => 'Beispiel für Caddyfile',
            'desc' => 'Die Datei flute.Caddyfile.example. Sie wird nicht automatisch angewendet',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'Für php -S, wenn der public-Ordner nicht festgelegt werden kann',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'Am häufigsten; unterstützt .htaccess',
            'restart' => 'Starte Apache über das :stack-Panel neu',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf oder sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server, IIS-Manager',
            'file' => 'IIS-Manager → Websites → Standardeinstellungen → Physischer Pfad',
            'restart' => 'iisreset',
        ],
        'caddy' => [
            'label' => 'Caddy',
            'desc' => 'Caddyfile',
            'restart' => 'sudo systemctl reload caddy',
        ],
        'litespeed' => [
            'label' => 'LiteSpeed',
            'desc' => 'WebAdmin-Konsole / OpenLiteSpeed',
            'file' => 'WebAdmin → Virtuelle Hosts → Allgemein → Dokumentenstamm',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'PHP integriert',
            'desc' => 'php -S für die lokale Entwicklung',
            'file' => 'Startbefehl (Terminal im Projektstamm)',
            'restart' => 'Stoppe den Server (Strg+C) und starte ihn erneut mit -t public',
        ],
        'unknown' => [
            'label' => 'Sonstige',
            'desc' => 'Unbekannt oder nicht in der Liste',
            'file' => 'Deine Webserver-Konfiguration (virtueller Host)',
            'code' => 'Lege das Stammverzeichnis des virtuellen Hosts fest auf:
:path',
            'restart' => 'Starte den Webserver nach dem Speichern der Konfiguration neu',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker: Richte den Webserver in der Compose-Datei auf /public aus und baue den Container neu.',
        'openserver' => 'Open Server: Domain → Stammordner → …/public festlegen (nicht das CMS-Stammverzeichnis).',
        'laragon' => 'Laragon: Menü → Apache/Nginx → Sites → Document Root → …/public',
        'xampp' => 'XAMPP: httpd-vhosts.conf → DocumentRoot auf …/public + AllowOverride All',
        'wamp' => 'Wamp: Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP: Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Wie bei Laravel: Der Webserver darf nur den public-Ordner ausliefern, nicht das Projektstammverzeichnis.',
            1 => 'Im Panel reicht es meist, das Document Root zu ändern; nginx/apache manuell zu bearbeiten ist selten nötig.',
            2 => 'Nach dem Ändern des Roots die Website speichern. Das Panel baut die Servereinstellungen selbst neu auf.',
        ],
        'php_value' => ':php+ (8.3 bevorzugt, falls verfügbar)',
        'generic_name' => 'Hosting-Panel',
        'generic_hint' => 'Im Website-Panel Document Root / Stammverzeichnis auf :path ändern',
        'generic_crumbs' => [
            0 => 'Websites',
            1 => 'deine Domain',
            2 => 'Einstellungen',
        ],
        'generic_root' => 'Document Root (Stammverzeichnis)',
        'generic_php' => 'PHP-Version',
        'generic_ext' => 'PHP-Erweiterungen',
        'generic_notes' => [
            0 => 'Suche nach einem Feld wie Document Root, Website-Verzeichnis, Ausführungsverzeichnis, Public-Pfad.',
            1 => 'Der Wert muss mit /public enden.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL: Websites → Website → Einstellungen → Website-Verzeichnis → Unterverzeichnis → public',
            'crumbs' => [
                0 => 'Websites',
                1 => 'deine Domain',
                2 => 'Einstellungen',
                3 => 'Website-Verzeichnis',
            ],
            'root_label' => 'Unterverzeichnis',
            'php_label' => 'PHP → Version für die Website',
            'ext_label' => 'PHP → Erweiterungen',
            'notes' => [
                0 => 'Website → Einstellungen → Tab „Website-Verzeichnis“: „Unterverzeichnis“ auf public setzen.',
                1 => 'Website → Einstellungen → Tab „Backend (PHP, Reverse Proxy usw.)“: PHP-FPM-Handler und Version ≥ :php.',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk: Websites & Domains → Domain → Hosting-Einstellungen → Document Root → :path',
            'crumbs' => [
                0 => 'Websites & Domains',
                1 => 'Domain',
                2 => 'Hosting & DNS',
                3 => 'Hosting-Einstellungen',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'PHP-Version',
            'ext_label' => 'PHP-Einstellungen / Erweiterungen',
            'notes' => [
                0 => 'Hosting-Einstellungen → Document Root: den public-Ordner auswählen (oder …/public eingeben).',
                1 => 'PHP: „FPM-Anwendung, bereitgestellt von nginx“ (oder Apache+FPM) und Version ≥ :php.',
                2 => 'open_basedir nicht so eng setzen, dass storage/ und vendor/ abgeschnitten werden.',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel: Domains → Domain → Document Root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'deine Domain / Subdomain',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'PHP-Version auswählen (MultiPHP / CloudLinux Selector)',
            'ext_label' => 'Erweiterungen in „PHP-Version auswählen“',
            'notes' => [
                0 => 'Domains → Stift neben Document Root → …/public festlegen (nicht das CMS-Stammverzeichnis in public_html).',
                1 => 'Wenn die Hauptdomain den Root nicht ändern kann, lege das CMS oberhalb von public_html ab und mappe public_html = public, oder nutze eine Subdomain mit Document Root = …/public.',
                2 => 'PHP-Version auswählen → Erweiterungen: benötigte Module aktivieren; veraltetes PHP 7 vermeiden.',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin: Domain Setup → Document Root → :path',
            'crumbs' => [
                0 => 'Account Manager',
                1 => 'Domain Setup',
                2 => 'Domain',
            ],
            'root_label' => 'Document Root / public_html-Pfad',
            'php_label' => 'PHP-Versionsauswahl',
            'ext_label' => 'PHP-Erweiterungen (CustomBuild / PHP-Einstellungen)',
            'notes' => [
                0 => 'Erstelle am besten eine Domain/Subdomain, deren Document Root bereits auf …/public zeigt.',
                1 => 'PHP-FPM + Version ≥ :php in den PHP-Einstellungen.',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager: WWW → WWW-Domains → Verzeichnis → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'WWW-Domains',
                2 => 'Domain',
                3 => 'Bearbeiten',
            ],
            'root_label' => 'Home-Verzeichnis / Verzeichnis',
            'php_label' => 'PHP-Version / Modus (PHP-FPM)',
            'ext_label' => 'PHP-Einstellungen → Module',
            'notes' => [
                0 => 'Wie in den Laravel-Anleitungen für ISPmanager: Site-Verzeichnis = public, PHP-Modus = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'Lege beim Erstellen der Domain sofort …/public als Home-Verzeichnis fest.',
                2 => 'Composer/CLI bei Bedarf aus dem Projektstamm ausführen (eine Ebene über public).',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP: Web → Bearbeiten → Benutzerdefiniertes Dokumentstammverzeichnis → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'Domain',
                2 => 'Bearbeiten',
            ],
            'root_label' => 'Benutzerdefiniertes Dokumentstammverzeichnis / Document Root',
            'php_label' => 'Backend-Vorlage / PHP-Version',
            'ext_label' => 'PHP-Module',
            'notes' => [
                0 => 'Domain bearbeiten → Benutzerdefiniertes Dokumentstammverzeichnis aktivieren → Verzeichnis = public (oder vollständiger Pfad …/public).',
                1 => 'Backend: PHP-FPM ≥ :php.',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP: Web → Domain bearbeiten → Document Root → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'Domain',
                2 => 'Bearbeiten',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'PHP-Version / Vorlage',
            'ext_label' => 'PHP-Module',
            'notes' => [
                0 => 'Setze Document Root auf …/public und speichere. Die Servereinstellungen aktualisieren sich von selbst.',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel: Website → Einstellungen → Ausführungsverzeichnis / Site-Verzeichnis → public',
            'crumbs' => [
                0 => 'Website',
                1 => 'Einstellungen',
                2 => 'Site-Verzeichnis',
            ],
            'root_label' => 'Website-Verzeichnis + Ausführungsverzeichnis',
            'php_label' => 'PHP-Version',
            'ext_label' => 'App Store / PHP-Erweiterungen',
            'notes' => [
                0 => 'Website-Verzeichnis = CMS-Stamm; Ausführungsverzeichnis = /public (typisches Laravel-Muster in aaPanel).',
                1 => 'Oder setze das Website-Verzeichnis direkt auf …/public.',
                2 => 'Software Store → PHP → Erweiterungen installieren: intl, fileinfo, pdo, zip, gmp, bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel: Websites → Verwalten → Root ändern → :path',
            'crumbs' => [
                0 => 'Websites',
                1 => 'Websites auflisten',
                2 => 'Verwalten',
                3 => 'Rewrite / Pfad',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'PHP-Version (PHP auswählen)',
            'ext_label' => 'PHP-Erweiterungen (LiteSpeed / lsphp)',
            'notes' => [
                0 => 'Verwalten → Document Root auf …/public ändern.',
                1 => 'PHP auswählen → lsphp ≥ :php.',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel: Sites → Root-Verzeichnis → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'Site',
                2 => 'Einstellungen',
            ],
            'root_label' => 'Root-Verzeichnis',
            'php_label' => 'PHP-Version',
            'ext_label' => 'PHP-Erweiterungen',
            'notes' => [
                0 => 'Root-Verzeichnis = …/public (CloudPanel erstellt den vhost).',
                1 => 'PHP-Version ≥ :php mit den erforderlichen Erweiterungen in den Site-Einstellungen.',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig: Sites → Website → Document Root → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'Website',
                2 => 'Optionen / Basis',
            ],
            'root_label' => 'Dokumentenstamm',
            'php_label' => 'PHP-Version / PHP-FPM',
            'ext_label' => 'PHP-Einstellungen',
            'notes' => [
                0 => 'Dokumentenstamm → …/public, PHP-FPM aktiv. Keine Konfigurationen zu bearbeiten.',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP: Domains → Document Root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'Domains auflisten',
                2 => 'Bearbeiten',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'PHP-Selector',
            'ext_label' => 'PHP-Module',
            'notes' => [
                0 => 'Document Root → …/public, PHP-Selector ≥ :php.',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin: Configure Website → Document Root → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'Dienste',
                2 => 'Configure Website',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'PHP-Version / Ausführungsmodus',
            'ext_label' => 'PHP-Konfiguration',
            'notes' => [
                0 => 'Configure Website → Document root = …/public; PHP-FPM-Modus.',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud: Web Application → Public Path → public',
            'crumbs' => [
                0 => 'Webanwendungen',
                1 => 'app',
                2 => 'Einstellungen',
            ],
            'root_label' => 'Public Path',
            'php_label' => 'PHP-Version',
            'ext_label' => 'PHP-Erweiterungen',
            'notes' => [
                0 => 'Wie Laravel auf RunCloud: App-Stamm = CMS-Stamm, Public Path = public.',
                1 => 'Lass Document Root nicht auf dem Repo-Stamm ohne Public Path.',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot: Apps → public folder → public',
            'crumbs' => [
                0 => 'Apps',
                1 => 'app',
                2 => 'Einstellungen',
            ],
            'root_label' => 'App-Stamm / public-Ordner',
            'php_label' => 'PHP-Version',
            'ext_label' => 'PHP-Erweiterungen',
            'notes' => [
                0 => 'Public-Ordner = public (Standard für Laravel-ähnliche Apps).',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor: Domains → Document root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'domain',
                2 => 'Einstellungen',
            ],
            'root_label' => 'Document root',
            'php_label' => 'PHP-Konfiguration',
            'ext_label' => 'PHP-Erweiterungen',
            'notes' => [
                0 => 'Document root = …/public.',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP: WWW → Document root → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'domain',
                2 => 'Einstellungen',
            ],
            'root_label' => 'Document root',
            'php_label' => 'PHP-Version',
            'ext_label' => 'PHP-Module',
            'notes' => [
                0 => 'Document root = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Hilfe',
        'nav_check' => 'Serverprüfung',
        'nav_diag' => 'Diagnose',
        'nav_docs' => 'Dokumentation',
        'nav_community' => 'Community',
        'nav_support' => 'Support kontaktieren',
        'help_title' => 'Brauchst du Hilfe?',
        'help_text' => 'Wenn dir diese Anleitung nicht geholfen hat, wende dich an den Support.',
        'help_btn' => 'Support kontaktieren',
        'crumb_docs' => 'Dokumentation',
        'crumb_root' => 'Document Root',
        'tag_shared' => 'Shared Hosting',
        'tag_vhost' => 'Virtueller Host',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Lokale Entwicklung',
        'tag_container' => 'Container',
        'qa_title' => 'Schnellaktionen',
        'qa_fix' => 'Automatisch beheben',
        'qa_fix_d' => 'Flute versucht, Hilfsdateien im Projekt anzulegen',
        'qa_guide' => 'Schritt-für-Schritt-Anleitung',
        'qa_guide_d' => 'Detaillierte Schritte mit Screenshots',
        'qa_copy' => 'Nachricht kopieren',
        'qa_copy_d' => 'Für Hosting-Support / Technikteam',
        'pick_title' => 'Wähle deinen Servertyp',
        'pick_sub' => 'Die Anleitung passt sich an das von dir genutzte Panel oder Setup an.',
        'pick_hint' => 'Nicht sicher, was du wählen sollst?',
        'pick_auto' => 'Automatisch erkennen',
        'checklist_title' => 'Document-Root-Checkliste',
        'checklist_sub' => 'Erledige die Schritte der Reihe nach. Etwa 2–3 Minuten.',
        'checklist_note' => 'Nach dem Speichern kann es ein paar Sekunden dauern, bis der Server die Änderungen übernimmt.',
        'status_done' => 'Erledigt',
        'status_fail' => 'Prüfen erforderlich',
        'status_progress' => 'In Bearbeitung',
        'status_wait' => 'Wartet',
        'back_hub' => 'Alle Server',
        'step_n' => 'Schritt :n von :total',
        'finish' => 'Abschließen & Website prüfen',
        'tip_path' => 'Der Pfad muss mit public enden:',
        'php_hint' => '8.2+',
        'shot_login_title' => 'Bei :panel anmelden',
        'shot_root_title' => 'Document Root auf public setzen',
        'shot_save_title' => 'Änderungen speichern',
        'shot_save_d' => 'Klicke auf Speichern und warte ein paar Sekunden.',
        'shot_check_title' => 'Öffne deine Website',
        'shot_check_d' => 'Diese Einrichtungsseite sollte verschwinden, wenn der Document Root korrekt ist.',
        'check' => [
            1 => [
                't' => 'Server erkennen',
                'd' => 'Servertyp erkannt',
            ],
            2 => [
                't' => 'Pfad abrufen',
                'd' => 'Der public-Pfad kann kopiert werden',
            ],
            3 => [
                't' => 'Hosting-Panel öffnen',
                'd' => 'Anmelden und Website-Einstellungen öffnen',
            ],
            4 => [
                't' => 'Document Root ändern',
                'd' => 'Auf den public-Ordner verweisen',
            ],
            5 => [
                't' => 'Änderungen speichern',
                'd' => 'Im Panel auf Speichern klicken',
            ],
            6 => [
                't' => 'Website prüfen',
                'd' => 'Neu laden und bestätigen, dass die Website funktioniert',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Im Panel anmelden',
                    'd' => 'Öffne dein Hosting-Kontrollpanel im Browser.',
                ],
                2 => [
                    't' => 'Domains / Websites öffnen',
                    'd' => 'Finde den Bereich, der deine Websites oder Domains auflistet.',
                ],
                3 => [
                    't' => 'Domain öffnen',
                    'd' => 'Wähle die Domain aus und klicke auf Verwalten / Bearbeiten / Einstellungen.',
                ],
                4 => [
                    't' => 'Document Root ändern',
                    'd' => 'Setze den Stammordner auf :path',
                ],
                5 => [
                    't' => 'Änderungen speichern',
                    'd' => 'Auf Speichern klicken und ein paar Sekunden warten.',
                ],
                6 => [
                    't' => 'Website prüfen',
                    'd' => 'Kehre hierher zurück und klicke auf „Erneut prüfen“. Diese Seite sollte dann verschwinden.',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'Bei cPanel anmelden',
                    'd' => 'Öffne das cPanel-Dashboard bei deinem Hoster.',
                ],
                2 => [
                    't' => 'Zu Domains wechseln',
                    'd' => 'Finde Domains (oder Addon-Domains / Subdomains).',
                ],
                3 => [
                    't' => 'Domain öffnen',
                    'd' => 'Klicke in der Liste neben deiner Domain auf Verwalten.',
                ],
                4 => [
                    't' => 'Document Root ändern',
                    'd' => 'Setze Document Root auf :path (muss mit public enden).',
                ],
                5 => [
                    't' => 'Speichern',
                    'd' => 'Speichere die Domain-Einstellungen.',
                ],
                6 => [
                    't' => 'Überprüfen',
                    'd' => 'Lade die Website neu. Diese Fehlerseite sollte dann verschwunden sein.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'Bei ISPmanager anmelden',
                    'd' => 'Öffne ISPmanager im Browser.',
                ],
                2 => [
                    't' => 'WWW → WWW-Domains',
                    'd' => 'Öffne die Liste der Websites.',
                ],
                3 => [
                    't' => 'Domain bearbeiten',
                    'd' => 'Wähle die Domain aus und öffne die Einstellungen.',
                ],
                4 => [
                    't' => 'Home-Verzeichnis',
                    'd' => 'Setze das Website-Verzeichnis auf :path',
                ],
                5 => [
                    't' => 'Speichern',
                    'd' => 'Speichere und wende die Änderungen an.',
                ],
                6 => [
                    't' => 'Überprüfen',
                    'd' => 'Lade die Website neu und prüfe, ob sie funktioniert.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Bei Plesk anmelden',
                    'd' => 'Öffne das Plesk-Panel.',
                ],
                2 => [
                    't' => 'Websites & Domains',
                    'd' => 'Öffne die Domain-Liste.',
                ],
                3 => [
                    't' => 'Hosting-Einstellungen',
                    'd' => 'Öffne die Hosting-Einstellungen für die Domain.',
                ],
                4 => [
                    't' => 'Document Root',
                    'd' => 'Setze Document Root auf :path',
                ],
                5 => [
                    't' => 'Anwenden / OK',
                    'd' => 'Speichere die Hosting-Einstellungen.',
                ],
                6 => [
                    't' => 'Überprüfen',
                    'd' => 'Lade die Website neu.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'Bei FASTPANEL anmelden',
                    'd' => 'Öffne FASTPANEL im Browser.',
                ],
                2 => [
                    't' => 'Sites',
                    'd' => 'Öffne die Liste der Sites.',
                ],
                3 => [
                    't' => 'Site-Einstellungen',
                    'd' => 'Öffne Einstellungen → Allgemein für die Site.',
                ],
                4 => [
                    't' => 'Document Root',
                    'd' => 'Setze „Document root / Корневая директория“ auf :path',
                ],
                5 => [
                    't' => 'Speichern',
                    'd' => 'Speichere die Site-Einstellungen.',
                ],
                6 => [
                    't' => 'Überprüfen',
                    'd' => 'Lade die Website neu.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'Bei DirectAdmin anmelden',
                    'd' => 'Öffne DirectAdmin.',
                ],
                2 => [
                    't' => 'Domain-Setup',
                    'd' => 'Öffne Account Manager → Domain Setup.',
                ],
                3 => [
                    't' => 'Domain auswählen',
                    'd' => 'Öffne die Domain, die du reparieren möchtest.',
                ],
                4 => [
                    't' => 'Document Root',
                    'd' => 'Richte Document Root auf :path aus',
                ],
                5 => [
                    't' => 'Speichern',
                    'd' => 'Domain-Einstellungen speichern.',
                ],
                6 => [
                    't' => 'Prüfen',
                    'd' => 'Website neu laden.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Apache-Konfiguration öffnen',
                    'd' => 'Virtuellen Host bearbeiten (httpd.conf / sites-available).',
                ],
                2 => [
                    't' => 'DocumentRoot finden',
                    'd' => 'DocumentRoot und Directory für diese Website suchen.',
                ],
                3 => [
                    't' => 'Pfad auf public setzen',
                    'd' => 'DocumentRoot muss :path sein',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All für dieses Directory setzen, wenn du .htaccess verwendest.',
                ],
                5 => [
                    't' => 'Apache neu starten',
                    'd' => 'Apache neu starten oder neu laden.',
                ],
                6 => [
                    't' => 'Prüfen',
                    'd' => 'Website im Browser neu laden.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'nginx-Konfiguration öffnen',
                    'd' => 'Server-Block für diese Website bearbeiten.',
                ],
                2 => [
                    't' => 'root finden',
                    'd' => 'root-Direktive suchen.',
                ],
                3 => [
                    't' => 'root auf public setzen',
                    'd' => 'root muss :path sein',
                ],
                4 => [
                    't' => 'PHP-Pfad',
                    'd' => 'fastcgi SCRIPT_FILENAME auf die public index.php zeigen lassen.',
                ],
                5 => [
                    't' => 'nginx neu laden',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Prüfen',
                    'd' => 'Website neu laden.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'IIS-Manager öffnen',
                    'd' => 'Internet Information Services Manager starten.',
                ],
                2 => [
                    't' => 'Website auswählen',
                    'd' => 'Wähle deine Website unter Sites aus.',
                ],
                3 => [
                    't' => 'Grundeinstellungen',
                    'd' => 'Grundeinstellungen → Physischer Pfad öffnen.',
                ],
                4 => [
                    't' => 'Physischen Pfad setzen',
                    'd' => 'Auf :path zeigen lassen',
                ],
                5 => [
                    't' => 'Übernehmen',
                    'd' => 'Speichern und bei Bedarf iisreset ausführen.',
                ],
                6 => [
                    't' => 'Prüfen',
                    'd' => 'Website neu laden.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Laragon öffnen',
                    'd' => 'Laragon-Menüleisten-App öffnen.',
                ],
                2 => [
                    't' => 'Sites / Menü',
                    'd' => 'Apache/Nginx → sites oder das Projektmenü öffnen.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Document Root auf den public-Ordner setzen.',
                ],
                4 => [
                    't' => 'Pfad',
                    'd' => ':path verwenden',
                ],
                5 => [
                    't' => 'Dienste neu laden',
                    'd' => 'Apache/Nginx über Laragon neu laden.',
                ],
                6 => [
                    't' => 'Prüfen',
                    'd' => 'Website-URL erneut öffnen.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'OpenServer öffnen',
                    'd' => 'Open Server Control Panel öffnen.',
                ],
                2 => [
                    't' => 'Domains',
                    'd' => 'Domain-Einstellungen für dieses Projekt öffnen.',
                ],
                3 => [
                    't' => 'Stammordner',
                    'd' => 'Stammordner der Website setzen.',
                ],
                4 => [
                    't' => 'public verwenden',
                    'd' => 'Stammordner muss :path sein',
                ],
                5 => [
                    't' => 'Speichern & neu starten',
                    'd' => 'Servermodule speichern und neu starten.',
                ],
                6 => [
                    't' => 'Prüfen',
                    'd' => 'Website neu laden.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'XAMPP-Konfiguration öffnen',
                    'd' => 'httpd-vhosts.conf bearbeiten (oder eine vhost-Oberfläche verwenden).',
                ],
                2 => [
                    't' => 'Vhost finden',
                    'd' => 'Den VirtualHost für diese Website finden.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'DocumentRoot auf :path setzen',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All innerhalb von Directory.',
                ],
                5 => [
                    't' => 'Apache neu starten',
                    'd' => 'Apache im XAMPP-Kontrollpanel neu starten.',
                ],
                6 => [
                    't' => 'Prüfen',
                    'd' => 'Website neu laden.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'Compose-/Image-Konfiguration öffnen',
                    'd' => 'Die Stelle finden, an der das DocumentRoot des Webservers gesetzt ist.',
                ],
                2 => [
                    't' => 'Auf public zeigen',
                    'd' => 'Das Root-Verzeichnis auf das public-Verzeichnis mounten oder setzen.',
                ],
                3 => [
                    't' => 'Pfad',
                    'd' => 'Im Container ist das üblicherweise /var/www/html/public oder :path',
                ],
                4 => [
                    't' => 'Neu bauen / neu erstellen',
                    'd' => 'Den Container neu erstellen, damit die Änderung wirksam wird.',
                ],
                5 => [
                    't' => 'Logs prüfen',
                    'd' => 'Sicherstellen, dass nginx/apache ohne Fehler startet.',
                ],
                6 => [
                    't' => 'Prüfen',
                    'd' => 'Die URL der Website öffnen.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Ein Terminal öffnen',
                    'd' => 'In den Projektordner wechseln (dort, wo diese index.php liegt).',
                ],
                2 => [
                    't' => 'Mit -t public starten',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'Nicht das Projekt-Root ausliefern',
                    'd' => 'Ohne -t public erscheint diese Fehlerseite.',
                ],
                4 => [
                    't' => 'Optionaler Router',
                    'd' => 'Falls nötig: php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'Die URL öffnen',
                    'd' => 'http://127.0.0.1:8080 aufrufen',
                ],
                6 => [
                    't' => 'Prüfen',
                    'd' => 'Diese Einrichtungsseite sollte nicht mehr erscheinen.',
                ],
            ],
        ],
    ],
];
