<?php

return [
    'locked' => 'Diese Website ist bereits installiert, aber ihre Einstellungen wurden überschrieben. Stellen Sie den Ordner config aus einer Sicherung wieder her. Für eine Neuinstallation löschen Sie die Datei storage/.installed.',
    'title' => 'Flute einrichten',
    'error_back' => 'Zurück zur Einrichtung',
    'requirements' => [
        'installed' => 'installiert',
        'not_installed' => 'nicht installiert',
        'writable' => 'beschreibbar',
        'not_writable' => 'nicht beschreibbar',
    ],
    'common' => [
        'next' => 'Weiter',
        'back' => 'Zurück',
        'change' => 'Ändern',
        'copy' => 'Kopieren',
        'language' => 'Sprache der Einrichtung',
        'checking' => 'Wird geprüft',
        'lost' => 'Der Server hat nicht geantwortet. Prüfen Sie die Verbindung und versuchen Sie es erneut.',
        'skip' => 'Überspringen',
    ],
    'lang' => [
        'title' => 'Sprache wählen',
    ],
    'host' => [
        'title' => 'Wo liegt die Website',
        'lead' => 'Wir zeigen, wo Sie in Ihrem Panel klicken müssen.',
        'detected' => 'Das sieht nach :panel aus. Falls nicht, wählen Sie Ihres aus.',
        'own_hint' => 'kein Panel, Zugang per SSH',
        'unsure' => 'Nicht sicher? Den Link zu Ihrem Panel finden Sie in der E-Mail Ihres Hosters.',
        'label' => 'Hosting',
    ],
    'check' => [
        'extensions' => 'Erweiterungen: :passed von :total',
        'folders' => 'Ordner für Dateien',
        'title' => 'Der Server braucht eine Korrektur',
        'lead' => ':passed von :total Prüfungen bestanden. Ohne die übrigen startet die Website nicht.',
        'again' => 'Erneut prüfen',
        'still' => 'Noch nicht behoben. Wenn Sie die Einstellungen gerade erst geändert haben, warten Sie eine Minute: Der Hoster übernimmt sie mit Verzögerung.',
        'guide' => 'So aktivieren Sie eine PHP-Erweiterung',
        'advice_title' => 'Der Server ist bereit, und er kann schneller sein',
        'advice_lead' => 'Nichts davon hält die Installation auf. Beheben Sie, was Sie können, solange das Hosting-Panel offen ist, oder fahren Sie fort.',
        'advice_more' => 'Ebenfalls einen Blick wert — die Installation hängt nicht davon ab:',
        'advice_later' => 'Nach der Installation prüft der Adminbereich zusätzlich Komprimierung und Caching auf der Live-Website und hält diese Liste unter „Über das System“ bereit.',
        'speed_guide' => 'Wo sich die Website beschleunigen lässt',
        'ext' => [
            'title' => 'Die PHP-Erweiterung „:name“ ist nicht aktiviert',
            'text' => 'Sie wird in den PHP-Einstellungen Ihres Hostings eingeschaltet.',
        ],
        'php' => [
            'title' => 'PHP :name oder neuer ist erforderlich',
            'text' => 'Die Website läuft mit PHP :current. Die Version ändern Sie in den Website-Einstellungen Ihres Hostings.',
        ],
        'dir' => [
            'title' => 'Der Ordner „:name“ ist nicht beschreibbar',
            'text' => 'Die Website speichert dort Dateien. Machen Sie den Benutzer, unter dem die Website läuft, zum Besitzer dieses Ordners.',
        ],
    ],
    'db' => [
        'title' => 'Datenbank verbinden',
        'lead' => 'Darin speichert die Website Spieler, Käufe und Einstellungen. Eine Datenbank legen Sie im Panel Ihres Hostings in einer Minute an.',
        'kind' => 'Datenbanktyp',
        'name' => 'Datenbankname',
        'user' => 'Datenbankbenutzer',
        'password' => 'Datenbankpasswort',
        'password_ph' => 'Passwort einfügen – wir prüfen es selbst',
        'owner_password' => 'Passwort des Inhaberkontos',
        'host' => 'Datenbankserver',
        'port' => 'Port',
        'busy' => 'Verbindung wird geprüft',
        'saved' => 'Die Datenbank ist bereits verbunden. Sie müssen das Passwort nicht noch einmal eingeben.',
        'guide' => 'Woher Sie diese Daten bekommen',
        'guide_note' => 'Kein Zugang zum Panel? Ihr Hoster schickt dieselben Daten per E-Mail, sobald die Datenbank angelegt ist.',
        'prefix_note' => 'Das Panel setzt „:prefix“ vor den Namen der Datenbank und des Benutzers – geben Sie beide vollständig ein.',
        'ok' => [
            'empty' => 'Verbunden: :server, die Datenbank ist leer.',
            'used' => 'Verbunden: :server. Die Datenbank enthält bereits Tabellen (:count) – die Website legt ihre eigenen daneben an.',
            'missing' => 'Verbunden: :server. Die Datenbank „:database“ gibt es noch nicht – sie wird bei der Installation angelegt.',
        ],
        'err' => [
            'name' => 'Ein Datenbankname darf nur lateinische Buchstaben, Ziffern und Unterstriche enthalten.',
            'name_empty' => 'Geben Sie den Datenbanknamen ein.',
            'user_empty' => 'Geben Sie den Datenbankbenutzer ein.',
            'host' => 'Die Adresse des Datenbankservers enthält überflüssige Zeichen. Meist lautet sie localhost.',
            'port' => 'Der Port ist eine Zahl: meist 3306 bei MySQL und 5432 bei PostgreSQL.',
            'driver' => 'Die PHP-Erweiterung „:driver“ ist auf dem Server nicht aktiviert. Ohne sie erreicht die Website diese Art von Datenbank nicht.',
            'denied' => 'Benutzer oder Passwort stimmen nicht. Prüfen Sie beides im Panel Ihres Hostings, im Bereich Datenbanken.',
            'unreachable' => 'Der Datenbankserver antwortet nicht. Prüfen Sie Adresse und Port: meist localhost und 3306.',
            'no_access' => 'Das Passwort stimmt, aber der Benutzer hat keinen Zugriff auf die Datenbank „:database“. Geben Sie ihm den Zugriff im Panel Ihres Hostings.',
            'cannot_create' => 'Die Datenbank „:database“ gibt es nicht, und dieser Benutzer darf keine anlegen. Legen Sie sie im Panel Ihres Hostings an und versuchen Sie es erneut.',
            'old' => ':server :current ist zu alt. Erforderlich ist Version :required oder neuer.',
            'taken' => 'In dieser Datenbank ist bereits eine Flute-Website installiert. Wählen Sie eine leere Datenbank oder entfernen Sie die alten Tabellen.',
            'unknown' => 'Die Verbindung zur Datenbank ist fehlgeschlagen. Prüfen Sie Serveradresse, Datenbankname, Benutzer und Passwort.',
        ],
    ],
    'you' => [
        'title' => 'Sie und Ihre Website',
        'lead' => 'Mit diesem Konto melden Sie sich als Inhaber an.',
        'email' => 'E-Mail',
        'password' => 'Passwort',
        'password_ph' => 'Mindestens 8 Zeichen',
        'generate' => 'Generieren',
        'site' => 'Name der Website',
        'site_ph' => 'Zum Beispiel Arena Community',
        'login' => 'Anmeldename',
        'url' => 'Adresse der Website',
        'timezone' => 'Zeitzone',
        'language' => 'Sprache der Website',
        'key_ok' => 'Der Schlüssel ist gespeichert. Die Website wird nach Abschluss der Installation verbunden.',
        'key_bad' => 'Der Schlüssel hat nicht funktioniert. Kopieren Sie ihn noch einmal aus Ihrem Konto auf flute-cms.com.',
        'preview' => 'Eine Skizze Ihrer Website. Sie füllt sich mit Ihren Antworten.',
        'owner' => 'Inhaber',
        'err' => [
            'email' => 'Prüfen Sie die E-Mail: Die Adresse enthält einen Fehler.',
            'login' => 'Ein Anmeldename besteht aus 6 bis 20 lateinischen Buchstaben, Ziffern, Punkten, Bindestrichen oder Unterstrichen.',
            'password' => 'Das Passwort muss mindestens 8 Zeichen lang sein.',
            'name' => 'Geben Sie den Namen der Website ein, höchstens 100 Zeichen.',
            'url' => 'Die Adresse der Website muss mit http:// oder https:// beginnen.',
            'timezone' => 'Die Zeitzone konnte nicht erkannt werden.',
            'owner' => 'Das Inhaberkonto existiert bereits. Geben Sie sein Passwort ein, um die Installation fortzusetzen.',
        ],
    ],
    'game' => [
        'title' => 'Was spielt Ihre Community',
        'lead' => 'Wir richten ein fertiges Design und Seiten für dieses Spiel ein. Sie können beides später ändern.',
        'database' => 'Datenbank',
        'owner' => 'Inhaber',
        'install' => 'Installieren',
        'welcome' => 'Community für :game',
        'none' => 'Es gibt keine fertigen Sets. Die Website wird leer installiert; das Design richten Sie in Studio ein.',
    ],
    'key' => [
        'title' => 'Flute-Schlüssel',
        'lead' => 'Der Schlüssel aus Ihrem Konto auf flute-cms.com schaltet Updates für Flute und den Modulkatalog frei. Sie können diesen Schritt überspringen und den Schlüssel später im Adminbereich hinzufügen.',
        'label' => 'Schlüssel',
        'mods_title' => 'Was mit der Website installiert wird',
        'mods_wait' => 'Geben Sie den Schlüssel ein – wir zeigen die Module, die Sie sofort installieren können.',
        'mods_lead' => 'Die markierten Module werden direkt nach der Website installiert.',
        'mods_none' => 'Der Modulkatalog ist gerade nicht erreichbar. Module können Sie später im Adminbereich installieren.',
        'mods_later' => 'Der Schlüssel ist verbunden. Module installieren Sie im Adminbereich unter „Erweiterungen“.',
        'mods_recommended' => 'Empfohlen für Ihr Spiel',
    ],
    'server' => [
        'title' => 'Spielserver hinzufügen',
        'lead' => 'Die Website zeigt seinen Status, die Karte und die Spieler. Sie können diesen Schritt überspringen und später einen Server hinzufügen.',
        'address' => 'Serveradresse',
        'map' => 'Karte',
        'players' => 'Spieler',
        'card_wait' => 'Hier erscheint Ihr Server',
        'online' => 'Der Server antwortet: :name.',
        'offline' => 'Der Server hat nicht geantwortet. Wir fügen ihn trotzdem hinzu – Adresse und Port können Sie im Adminbereich korrigieren.',
        'bad' => 'Eine Adresse sieht so aus: 1.2.3.4:27015 oder play.example.com.',
    ],
    'steam' => [
        'title' => 'Anmeldung mit Steam',
        'lead' => 'Spieler können sich über Steam anmelden, und Sie verknüpfen Ihr eigenes Konto direkt nach der Installation. Dafür brauchen Sie einen Schlüssel für die Steam Web API, er ist kostenlos. Sie können diesen Schritt überspringen.',
        'label' => 'Schlüssel für die Steam Web API',
        'get' => 'Schlüssel auf der Steam-Website holen',
        'domain' => 'Tragen Sie :host in das Feld „Domain Name“ ein.',
        'ok' => 'Der Schlüssel hat das richtige Format. Steam prüft ihn bei der ersten Anmeldung.',
        'bad' => 'Ein Steam-Schlüssel hat 32 Zeichen: Ziffern und die Buchstaben A bis F.',
    ],
    'cron' => [
        'title' => 'Hintergrundaufgaben einschalten',
        'lead' => 'Ohne sie werden keine E-Mails und Benachrichtigungen verschickt, keine Updates installiert, und alles Zeitgesteuerte bleibt liegen: Käufe laufen nicht ab, Datenexporte starten nicht. Fügen Sie im Aufgabenplaner Ihres Hostings eine Aufgabe hinzu, die jede Minute läuft.',
        'guide' => 'Wo Sie die Aufgabe hinzufügen',
        'waiting' => 'Wir warten auf den ersten Lauf. Das dauert meist bis zu einer Minute.',
        'ok' => 'Die Hintergrundaufgaben laufen.',
        'later' => 'Sie können fortfahren und sie später einschalten – der Adminbereich erinnert Sie daran.',
        'skip' => 'Mache ich später',
        'added' => 'Das Installationsprogramm hat die Aufgabe bereits im Aufgabenplaner des Panels angelegt, Sie müssen nichts tun. Sie läuft einmal pro Minute.',
    ],
    'connect' => [
        'via' => 'Über :panel',
        'manual' => 'Mache ich selbst',
        'lead' => 'Das Installationsprogramm legt die Datenbank selbst an und fügt die Hintergrundaufgaben hinzu. Dafür braucht es Ihre Anmeldung im Panel.',
        'address' => 'Adresse des Panels',
        'site' => 'Website',
        'pick' => 'Im Panel gibt es mehrere Websites. Wählen Sie die aus, die Sie installieren, und klicken Sie erneut.',
        'no_sites' => 'Das Panel hat für diese Anmeldung keine Websites angezeigt.',
        'login' => 'Benutzername im Panel',
        'secret' => 'Passwort für das Panel',
        'hint_hestia' => 'Nötig ist der Administrator des Panels. Statt des Passworts geht auch ein Zugriffsschlüssel.',
        'hint_plesk' => 'Die Datenbank kann jeder Plesk-Benutzer anlegen; die Aufgabe und die Erweiterungen fügt nur der Serveradministrator hinzu. Statt des Passworts geht auch ein API-Schlüssel.',
        'guide' => 'Was das Installationsprogramm tut',
        'steps' => 'Es legt eine Datenbank und ihren Benutzer mit einem sicheren Passwort an.
Es fügt im Aufgabenplaner eine Aufgabe hinzu, die jede Minute läuft.
Es trägt die Datenbankdaten selbst hier ein – Sie müssen nichts übertragen.',
        'note' => 'Die Anmeldung wird nur einmal verwendet und nirgends gespeichert.',
        'go' => 'Datenbank anlegen',
        'busy' => 'Die Datenbank wird im Panel angelegt…',
        'made' => 'Die Datenbank „:name“ wurde über :panel angelegt.',
        'made_cron' => 'Die Hintergrundaufgaben wurden ebenfalls hinzugefügt.',
        'ext_via' => 'Über :panel aktivieren',
        'ext_go' => 'Erweiterungen aktivieren',
        'ext_busy' => 'Das Panel installiert die Erweiterungen. Das dauert meist weniger als eine Minute; die Seite aktualisiert sich von selbst.',
        'ext_left' => 'Diese Erweiterungen gibt es im Panel nicht: :names. Aktivieren Sie sie mit der Anleitung rechts.',
        'err' => [
            'auth' => 'Das Panel hat Benutzername oder Passwort nicht akzeptiert.',
            'address' => 'Das Installationsprogramm spricht nur mit einem Panel auf diesem Server. Geben Sie 127.0.0.1 mit dem Port des Panels ein, zum Beispiel 127.0.0.1:8888.',
            'unreachable' => 'Das Panel antwortet auf diesem Server nicht. Erledigen Sie diesen Schritt selbst – die Anleitung steht rechts.',
            'rights' => 'Das Panel erlaubt diesem Benutzer das nicht. Melden Sie sich als Serveradministrator an oder erledigen Sie den Schritt selbst.',
            'limit' => 'In Ihrem Tarif im Panel sind keine Datenbanken oder geplanten Aufgaben mehr frei.',
            'exists' => 'Eine Datenbank mit diesem Namen gibt es bereits. Legen Sie selbst eine unter einem anderen Namen an.',
            'twofa' => 'Das Panel verlangt bei der Anmeldung einen Code, und so kann sich das Installationsprogramm nicht anmelden. Erledigen Sie den Schritt selbst.',
            'hestia_blocked' => 'HestiaCP nimmt keine Anfragen vom Server selbst an. Führen Sie dort als root aus: v-add-sys-api-ip 127.0.0.1 – und klicken Sie erneut.',
            'hestia_off' => 'Die API ist in HestiaCP ausgeschaltet. Schalten Sie sie ein: „Server settings“, „System“, „API“.',
            'unknown' => 'Das Panel hat mit einem Fehler geantwortet. Erledigen Sie den Schritt selbst – die Anleitung steht rechts.',
        ],
    ],
    'run' => [
        'title' => 'Installation läuft',
        'lead' => 'Meist dauert es weniger als eine Minute. Falls etwas dazwischenkommt, öffnen Sie diese Seite erneut – wir machen an derselben Stelle weiter.',
        'database' => 'Datenbank wird verbunden',
        'schema' => 'Datenbank wird vorbereitet',
        'tables' => 'Tabellen und Rollen werden angelegt',
        'account' => 'Ihr Konto und Ihre Website werden angelegt',
        'starter' => 'Seiten und Design werden vorbereitet',
        'extras' => 'Server und Steam-Anmeldung werden hinzugefügt',
        'finish' => 'Wir prüfen, ob alles funktioniert',
        'failed' => 'Die Installation ist stehen geblieben',
        'retry' => 'Erneut versuchen',
        'fix' => 'Antworten korrigieren',
        'building' => 'Die Website wird aufgebaut.',
        'slow' => 'Läuft noch, seit :time.',
        'err' => [
            'unknown' => 'Diesen Installationsschritt gibt es nicht.',
            'order' => 'Zuerst muss der vorherige Schritt durchlaufen. Laden Sie die Seite neu.',
            'database' => 'Die Datenbankverbindung konnte nicht gespeichert werden. Prüfen Sie, ob der Ordner config beschreibbar ist.',
            'schema' => 'Die Datenbank konnte nicht vorbereitet werden. Details stehen in storage/logs. Versuchen Sie es erneut.',
            'tables' => 'Die Tabellen konnten nicht angelegt werden. Details stehen in storage/logs. Versuchen Sie es erneut.',
            'account' => 'Das Konto konnte nicht angelegt werden. Details stehen in storage/logs. Versuchen Sie es erneut.',
            'starter' => 'Die Seiten konnten nicht vorbereitet werden.',
            'extras' => 'Server und Steam konnten nicht hinzugefügt werden. Sie können beides später im Adminbereich einrichten.',
            'finish' => 'Die Installation konnte nicht abgeschlossen werden. Details stehen in storage/logs.',
            'no_owner' => 'Das Inhaberkonto hat keine Rechte. Gehen Sie zurück zu „Sie und Ihre Website“ und legen Sie es neu an.',
            'db_locked' => 'Das Inhaberkonto liegt bereits in dieser Datenbank, deshalb lässt sich die Datenbank jetzt nicht mehr wechseln.',
            'db_lost' => 'Die Datenbank antwortet nicht. Gib das Passwort des Inhaberkontos ein, um eine andere zu verbinden.',
            'db_lost_old' => 'Die Datenbank antwortet nicht, und diese Installation hat keinen Inhabereintrag, gegen den sich ein Passwort prüfen ließe. Korrigiere die Verbindung in config/database.php.',
        ],
    ],
    'done' => [
        'title' => '„:name“ ist installiert',
        'ready' => 'Ihre Website ist fertig',
        'lead_in' => 'Sie sind bereits als Inhaber angemeldet.',
        'lead_out' => 'Melden Sie sich auf der Website mit der E-Mail und dem Passwort an, die Sie gerade eingegeben haben — der Adminbereich öffnet sich nach der Anmeldung.',
        'admin' => 'Adminbereich öffnen',
        'draft' => 'Die Seiten und das Design für :game sind als Entwurf gespeichert. Öffnen Sie den Editor, sehen Sie alles durch und veröffentlichen Sie es.',
        'studio' => 'Editor öffnen',
        'steam' => 'Steam verknüpfen',
        'mods_run' => 'Module werden installiert, :at von :count: :name',
        'mods_ok' => 'Installierte Module: :count.',
        'mods_unbound' => 'Die Module wurden nicht installiert: Die Website ist noch nicht mit Flute verbunden. Verbinden Sie sie im Adminbereich unter „Erweiterungen“.',
        'mods_bad' => 'Nicht installiert: :names. Installieren Sie sie im Adminbereich, dort sehen Sie den Grund.',
        'site' => 'Website öffnen',
        'next' => 'In der Seitenleiste des Adminbereichs wartet „Erste Schritte“: Logo, Zahlungen, Rollen.',
        'link_title' => 'Server mit der Website verbinden',
        'link_text' => 'Installieren Sie das Plugin auf dem Spielserver und führen Sie den Befehl in dessen Konsole aus. Der Befehl wird nur einmal angezeigt – kopieren Sie ihn jetzt.',
        'link_download' => 'Plugin herunterladen',
    ],
    'panels' => [
        'last' => 'Übertragen Sie Name, Benutzer und Passwort in die Felder links.',
        'back' => 'Kommen Sie hierher zurück und klicken Sie auf „Erneut prüfen“.',
        'fast' => [
            'db' => 'Öffnen Sie im Menü „Management“, dann „Databases“.
Klicken Sie auf „New database“. Legen Sie einen Namen und ein Passwort fest – den Benutzernamen trägt das Panel selbst ein.',
            'ext' => 'Öffnen Sie im Menü „Management“, dann „PHP“.
Wählen Sie auf dem Tab „PHP modules“ die PHP-Version Ihrer Website, suchen Sie die Erweiterung und klicken Sie in ihrer Zeile auf das Installationssymbol.',
            'cron' => 'Öffnen Sie im Menü „Management“, dann „Scheduler“, und klicken Sie auf „New task“.
Wechseln Sie in den „Classic mode“ und fügen Sie die ganze Zeile in das Feld „Task“ ein.',
            'speed' => 'Öffnen Sie die Website-Karte, dann „Settings“, den Tab „Backend (PHP, Reverse proxy, etc.)“, und wählen Sie den Handler PHP-FPM.
Aktivieren Sie im Tab „Static content“ „Enable Gzip“, stellen Sie die Komprimierungsstufe auf 5 und eine „Caching period (days)“ ein, zum Beispiel 30.
Wählen Sie im Tab „HTTPS“ ein Zertifikat unter „SSL certificate (https)“ — danach wird „Enable HTTP2“ verfügbar.
Installieren Sie Redis unter „Applications“ und geben Sie es der Website dann per SSH über einen Socket frei, nicht über TCP ohne Passwort: Dann legt der Installer dort den Cache der Website ab.
OPcache ist im PHP des Panels schon eingeschaltet. Damit es Dateien nicht ständig neu prüft, öffnen Sie in der Website-Karte „PHP settings“, suchen opcache.validate_timestamps und setzen es auf 0.',
        ],
        'isp' => [
            'db' => 'Öffnen Sie „Databases“ und klicken Sie auf „Create a database“.
Legen Sie einen Namen, einen Benutzer und ein Passwort fest. Das Panel kann das Passwort erzeugen.',
            'ext' => 'Öffnen Sie „PHP“ und wählen Sie die PHP-Version Ihrer Website.
Klicken Sie unter „Extensions“ bei der gewünschten Erweiterung auf „Install“ oder „Enable“.',
            'cron' => 'Öffnen Sie „CRON jobs“ und legen Sie eine Aufgabe an.',
            'speed' => 'Wählen Sie in den Einstellungen der Website den PHP-Modus „FastCGI (Nginx + PHP-FPM)“.
Schalten Sie in denselben Einstellungen die Komprimierung mit Stufe 5 und das Caching für statische Dateien ein.
Wählen Sie unter „PHP“ die Version der Website und aktivieren Sie opcache unter „Extensions“.
HTTP/2 schaltet der Administrator in den Webserver-Einstellungen ein — jede Website mit SSL-Zertifikat erhält es.',
        ],
        'hestia' => [
            'db' => 'Öffnen Sie den Tab „DB“ und klicken Sie auf „Add Database“.
Legen Sie einen Namen, einen Benutzer und ein Passwort fest.',
            'ext' => 'Verbinden Sie sich per SSH mit dem Server.
Führen Sie den Befehl unten aus.',
            'cron' => 'Öffnen Sie den Tab „CRON“ und klicken Sie auf „Add Cron Job“.',
            'speed' => 'Öffnen Sie „Web“, bearbeiten Sie die Website und schalten Sie SSL mit Let\'s Encrypt ein.
PHP-Einstellungen gehören in den PHP-FPM-Pool der Website oder in .user.ini: Fügen Sie die Zeilen unten hinzu und starten Sie PHP neu.
Installieren Sie Redis per SSH (apt install redis-server) und geben Sie es der Website nur über einen Socket frei, nicht über TCP ohne Passwort: Dann legt der Installer dort den Cache der Website ab.',
        ],
        'cpanel' => [
            'db' => 'Öffnen Sie unter „Databases“ den „Database Wizard“.
Legen Sie eine Datenbank und einen Benutzer an. Setzen Sie im Schritt mit den Rechten das Häkchen bei „All privileges“.',
            'ext' => 'Öffnen Sie unter „Software“ den Punkt „Select PHP Version“ und setzen Sie das Häkchen bei der Erweiterung.
Gibt es diesen Punkt nicht, aktiviert der Support Ihres Hosters die Erweiterungen – schreiben Sie ihm.',
            'cron' => 'Öffnen Sie unter „Advanced“ den Punkt „Cron Jobs“ und klicken Sie auf „Add New Cron Job“.',
            'speed' => 'Öffnen Sie unter „Software“ „Optimize Website“ und wählen Sie „Compress All Content“.
OPcache und HTTP/2 richtet der Serveradministrator in WHM unter „EasyApache 4“ ein: die Erweiterung opcache und das Modul mod_http2. Bei Shared Hosting wenden Sie sich an den Support.
Auch Redis installiert bei cPanel der Administrator.',
        ],
        'plesk' => [
            'db' => 'Öffnen Sie in „Websites & Domains“ den Punkt „Databases“ und klicken Sie auf „Add Database“.
Legen Sie im selben Fenster einen Benutzer und ein Passwort an.',
            'ext' => 'Öffnen Sie „Tools & Settings“, dann „PHP Settings“.
Wählen Sie die PHP-Version Ihrer Website und setzen Sie auf dem Tab „Extensions“ das Häkchen bei der Erweiterung. Diesen Bereich sieht nur der Serveradministrator.',
            'cron' => 'Öffnen Sie in „Websites & Domains“ den Punkt „Scheduled Tasks“ und klicken Sie auf „Add Task“.
Wählen Sie bei „Run“ die Option „Cron style“ und geben Sie * * * * * ein.',
            'speed' => 'Öffnen Sie unter „Websites & Domains“ die „PHP“-Einstellungen der Website und schalten Sie opcache.enable ein.
Stellen Sie für die Website ein SSL-Zertifikat aus: Damit liefert Plesk die Seiten über HTTP/2 aus und komprimiert sie selbst mit brotli.
Der Administrator kann PHP und nginx in einem Schritt optimieren: „Tools & Settings“, „Performance Booster“.
Redis installiert der Serveradministrator (per SSH oder mit der Docker-Erweiterung); der Installer nutzt es nur über einen Socket, der für andere Konten gesperrt ist, oder mit Passwort.',
        ],
        'own' => [
            'name' => 'Eigener Server',
            'db' => 'Verbinden Sie sich per SSH mit dem Server und öffnen Sie die MySQL-Konsole.
Führen Sie die Befehle unten mit Ihrem eigenen Passwort aus.',
            'ext' => 'Verbinden Sie sich per SSH mit dem Server.
Führen Sie den Befehl unten aus.',
            'cron' => 'Führen Sie crontab -e als Benutzer der Website aus und fügen Sie die Zeile hinzu.',
            'speed' => 'Legen Sie die PHP-Zeilen unten in eine Datei im Ordner conf.d Ihres PHP (zum Beispiel 99-flute.ini) und starten Sie PHP-FPM neu.
Installieren Sie Redis (apt install redis-server) und geben Sie es der Website nur über einen Socket frei, nicht über TCP ohne Passwort: Dann legt der Installer dort den Cache der Website ab.
Schalten Sie HTTPS und HTTP/2 in nginx oder Apache ein. Nach der Installation zeigt der Adminbereich fertige Zeilen für Ihren Server.',
        ],
    ],
];
