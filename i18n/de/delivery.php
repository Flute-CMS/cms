<?php

return [
    'section' => 'Seitenauslieferung',
    'snippet' => 'Konfigurationsausschnitt: :target',
    'recheck' => 'Erneut prüfen',
    'rechecked' => 'Auslieferungsprüfung abgeschlossen',
    'ioncube_paths' => [
        'title' => 'ionCube-Loader-Pfade festlegen',
        'text' => 'Beschränke die Loader-Prüfung auf Verzeichnisse mit verschlüsselten Modulen. Füge diese Zeile zu den PHP-Einstellungen der Website hinzu.',
    ],
    'builtin_server' => [
        'title' => 'Die Website läuft auf dem eingebauten PHP-Server',
        'text' => 'Er ist für die Entwicklung gedacht: eine Anfrage nach der anderen, kein HTTP/2, keine Komprimierung. Für eine Live-Website nutzen Sie nginx oder Apache mit PHP-FPM oder FrankenPHP.',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression ist aktiviert',
        'text' => 'PHP komprimiert die Ausgabe selbst, daher lassen Flute und der Server die Seiten in Ruhe, um sie nicht doppelt zu komprimieren. Schalten Sie es aus, dann übernimmt Flute oder der Server.',
    ],
    'unchecked' => [
        'title' => 'Die Auslieferung wurde noch nicht geprüft',
        'text' => 'Die Prüfung läuft alle sechs Stunden von selbst, nachdem ein Besucher die Seite erhalten hat. Starten Sie sie jetzt mit „Erneut prüfen“.',
    ],
    'probe_failed' => [
        'title' => 'Die Auslieferung konnte nicht geprüft werden',
        'text' => 'Die Website hat sich unter der Adresse aus den Einstellungen nicht selbst geantwortet (:reason). Prüfen Sie, ob die Website-Adresse stimmt und der Server sie öffnen kann.',
    ],
    'probe_status' => [
        'title' => 'Die Startseite antwortete mit :status',
        'text' => 'Die Prüfung liest die Startseite. Solange sie nicht 200 liefert (Wartung, Weiterleitung), lassen sich Komprimierung und Caching nicht prüfen.',
    ],
    'double_compression' => [
        'title' => 'Seiten werden doppelt komprimiert',
        'text' => 'Der Browser erhält eine unlesbare Seite. Die Komprimierung ist sowohl in PHP als auch zusätzlich im Server aktiv: Behalten Sie eine, schalten Sie die Ausgabekomprimierung von PHP oder den zusätzlichen Filter in der Serverkonfiguration aus.',
    ],
    'html_by_server' => [
        'title' => 'Der Server komprimiert die Seiten (:encoding)',
        'text' => 'Flute hat das erkannt und komprimiert sie nicht selbst.',
    ],
    'html_uncompressed' => [
        'title' => 'Seiten gehen unkomprimiert raus',
        'text' => 'Jede Seite ist 4–6 Mal schwerer als nötig. Schalten Sie die Komprimierung im Server ein — Flute erkennt das bei der nächsten Prüfung und komprimiert nicht mehr selbst.',
    ],
    'html_brotli' => [
        'title' => 'PHP komprimiert die Seiten (:encoding)',
        'text' => 'Das funktioniert, aber brotli und zstd sind 15–25 % kleiner, und diesem PHP fehlt die Erweiterung dafür. Schalten Sie sie im Server ein — Flute erkennt das bei der nächsten Prüfung und komprimiert nicht mehr selbst.',
    ],
    'html_by_php' => [
        'title' => 'PHP komprimiert die Seiten (:encoding)',
        'text' => 'Der Server komprimiert die Seiten nicht, daher macht es Flute.',
    ],
    'asset_cache' => [
        'title' => 'Styles und Skripte werden nicht lange gecacht',
        'text' => 'Eine Datei mit Version in der Adresse (?v=) sollte „public, max-age=31536000, immutable“ tragen, erhält aber „:value“. Der Browser lädt sie bei jedem Besuch neu. Meist liest der Server public/.htaccess nicht oder überschreibt den Header.',
    ],
    'asset_uncompressed' => [
        'title' => 'Styles und Skripte gehen unkomprimiert raus',
        'text' => 'Die Dateien kommen 3–5 Mal schwerer an. Schalten Sie im Server die Komprimierung statischer Dateien ein; Flute legt bereits fertige .br-Kopien daneben.',
    ],
    'asset_ok' => [
        'title' => 'Styles und Skripte sind komprimiert (:encoding) und werden ein Jahr gecacht',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => 'Styles und Skripte werden on the fly komprimiert (:encoding)',
        'text' => 'Der Server komprimiert sie bei jeder Anfrage, obwohl fertige .br-Kopien daneben liegen – sie sind etwa 30 % leichter. Lassen Sie den Dateiserver diese ausliefern.',
    ],
    'html_cache_header' => [
        'title' => 'Der Cache-Header der Seiten wird ersetzt',
        'text' => 'Flute sendet „no-cache“ mit einem ETag, der Browser erhält aber „:value“. :edge oder der Server ändert ihn — entfernen Sie dort die eigene Cache-Control-Regel für Seiten.',
    ],
    'html_etag' => [
        'title' => 'Das ETag der Seite geht unterwegs verloren',
        'text' => 'Ohne es kann der Browser nicht fragen, ob sich etwas geändert hat, und lädt jedes Mal die ganze Seite. :edge oder der Server entfernt es.',
    ],
    'html_304' => [
        'title' => 'Eine wiederholte Seitenanfrage erhält kein 304',
        'text' => 'Das ETag kommt an, aber die Antwort „nicht geändert“ erreicht den Browser nicht: :edge oder der Server fängt sie ab.',
    ],
    'html_revalidate' => [
        'title' => 'Seiten werden per ETag revalidiert',
        'text' => 'Eine unveränderte Seite kommt als 304 ohne Inhalt zurück.',
    ],
    'http2' => [
        'title' => 'Die Website läuft über HTTP/1.1',
        'text' => 'Über HTTP/2 laden Styles, Skripte und Schriften parallel über eine Verbindung, und 103 Early Hints funktionieren. Schalten Sie HTTP/2 zusammen mit HTTPS ein.',
    ],
    'hints_103' => [
        'title' => '103 Early Hints sind aktiv',
        'text' => 'Während die Seite erstellt wird, lädt der Browser schon die Schriften und die wichtigsten Styles.',
    ],
    'hints_cloudflare' => [
        'title' => 'Schalten Sie Early Hints in Cloudflare ein',
        'text' => 'Flute nennt Schriften und Styles im Link-Header, und Cloudflare macht daraus ein 103 für die nächsten Besucher: Speed → Optimization → Content Optimization → Early Hints.',
    ],
    'hints_link' => [
        'title' => 'Schriften und Styles stehen im Link-Header',
        'text' => 'Ein Proxy oder CDN vor der Website kann sie dem Browser früh als 103 senden.',
    ],
    'hints_need_http2' => [
        'title' => 'Early Hints warten auf HTTPS',
        'text' => 'FrankenPHP kann 103 senden, aber Browser nehmen es nur über HTTP/2 und HTTP/3 an — öffnen Sie die Website über https.',
    ],
    'hints_unavailable' => [
        'title' => '103 Early Hints sind auf diesem Server nicht verfügbar',
        'text' => 'PHP-FPM kann kein 103 vor der Antwort senden. FrankenPHP (auch hinter nginx mit early_hints) oder ein CDN wie Cloudflare kann es.',
    ],
    'environment' => [
        'title' => 'Die Website wird von :server ausgeliefert, :protocol',
        'text' => 'Flute entscheidet selbst, wer die Seiten komprimiert und wie Schriften und Styles früh rausgehen; unten steht, was der Server noch besser machen könnte.',
    ],
    'environment_edge' => [
        'title' => 'Die Website wird von :server ausgeliefert, :protocol, hinter :edge',
        'text' => 'Flute entscheidet selbst, wer die Seiten komprimiert und wie Schriften und Styles früh rausgehen; unten steht, was der Server noch besser machen könnte.',
    ],
    'images_no_gd' => [
        'title' => 'Bildvarianten werden nicht erstellt',
        'text' => 'Diesem PHP fehlt GD mit WebP oder AVIF, daher gehen Vorschaubilder als Originale in voller Größe raus. Installieren Sie die GD-Erweiterung (Paket php-gd), dann erstellt Flute selbst leichte Kopien.',
    ],
    'images_no_avif' => [
        'title' => 'Bilder werden nur zu WebP verkleinert',
        'text' => 'GD in diesem PHP ist ohne AVIF gebaut, das noch einmal 20–30 % leichter als WebP ist. Dafür braucht es PHP 8.1+ mit GD, gebaut mit libavif.',
    ],
    'images_ok' => [
        'title' => 'Bildvarianten: :formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => 'Der Ordner für Bildvarianten ist nicht beschreibbar',
        'text' => 'PHP kann keine verkleinerten Kopien in :path ablegen, daher erhalten Besucher die Originale. Geben Sie dem Benutzer, unter dem PHP läuft, Schreibrechte.',
    ],
    'avif_type' => [
        'title' => 'Der Server sendet AVIF als „:type“',
        'text' => 'Der Browser zeigt ein solches Bild nicht an. Fügen Sie den Typ image/avif zur Serverkonfiguration hinzu.',
    ],
    'variants_cache' => [
        'title' => 'Bildvarianten werden nicht lange gecacht',
        'text' => 'Eine Kopie ändert sich nie (ihr Name enthält das Datum des Originals), kommt aber mit „:value“, und der Browser fragt sie erneut an. Lassen Sie den Server public/.htaccess lesen oder setzen Sie den Header selbst.',
    ],
    'private_public' => [
        'title' => 'Private Dateien sind für alle offen: :folders',
        'text' => 'Private Dateien und Sicherungen liegen im gemeinsamen Bucket, und der ganze Bucket ist öffentlich lesbar: Wer einen Pfad kennt, kann sie herunterladen. Geben Sie mit der Bucket-Richtlinie unten nur assets/ frei oder geben Sie privaten Dateien und Sicherungen einen eigenen Bucket.',
    ],
    'probe_running' => [
        'title' => 'Die Auslieferung wird geprüft',
        'text' => 'Die Prüfung läuft gerade und dauert ein paar Sekunden — laden Sie die Seite neu.',
    ],
    'state_unwritable' => [
        'title' => 'Der Ordner :path ist nicht beschreibbar',
        'text' => 'Flute speichert dort, was die Auslieferungsprüfung gefunden hat. Solange PHP dort nicht schreiben kann, werden Komprimierung und Caching nicht geprüft.',
    ],
    'assets_unwritable' => [
        'title' => 'Kompilierte Styles und Skripte können nicht gespeichert werden',
        'text' => 'Flute schreibt sie samt fertigen brotli-Kopien unter :path. Machen Sie den Benutzer, unter dem PHP läuft, zum Besitzer dieses Ordners.',
    ],
    'memory_limit' => [
        'title' => 'Das PHP-Speicherlimit ist niedrig',
        'text' => 'Importe, Berichte und Updates können mittendrin abbrechen. Aktuell :value, setzen Sie 128M oder mehr.',
    ],
    'max_execution_time' => [
        'title' => 'Das Zeitlimit für die Ausführung ist kurz',
        'text' => 'Lange Vorgänge (Import, Backup, Update) werden abgebrochen. Aktuell :value s, setzen Sie 30 oder mehr.',
    ],
    'upload_max_filesize' => [
        'title' => 'Das Upload-Limit ist klein',
        'text' => 'Avatare, Banner und Modularchive über :value lassen sich nicht hochladen.',
    ],
    'post_max_size' => [
        'title' => 'Das POST-Limit ist klein',
        'text' => 'Große Formulare und Uploads werden abgeschnitten. Aktuell :value.',
    ],
    'performance_mode' => [
        'title' => 'Der Performance-Modus ist aus',
        'text' => 'Schalten Sie ihn in den Website-Einstellungen ein: Der DI-Container wird kompiliert, Konfiguration und Routen werden gecacht — ein messbarer Gewinn bei jeder Anfrage.',
    ],
    'opcache' => [
        'title' => 'OPcache ist aus',
        'text' => 'Ohne OPcache kompiliert PHP jede Datei bei jeder Anfrage neu. Das ist die günstigste Beschleunigung überhaupt — aktivieren Sie die Erweiterung.',
    ],
    'jit' => [
        'title' => 'JIT ist aus',
        'text' => 'Optional: eine kleine Beschleunigung für aufwendige Berechnungen.',
    ],
    'jit_no_opcache' => [
        'title' => 'JIT ist nicht verfügbar',
        'text' => 'JIT funktioniert nur zusammen mit OPcache, und die Erweiterung ist nicht installiert.',
    ],
    'opcache_validate' => [
        'title' => 'OPcache prüft Dateien bei jeder Anfrage erneut',
        'text' => 'PHP prüft bei jeder Anfrage jede Datei auf Änderungen. Schalten Sie das aus — Flute leert den Cache nach Speichern und Updates selbst.',
    ],
    'opcache_memory' => [
        'title' => 'Der OPcache-Speicher ist knapp',
        'text' => 'Unter Last startet der Code-Cache neu und die Website wird langsamer. Aktuell :value MB, setzen Sie 128 oder mehr.',
    ],
    'opcache_files' => [
        'title' => 'Zu wenige OPcache-Dateiplätze',
        'text' => 'Ein Teil des Codes wird nicht gecacht. Aktuell :value, setzen Sie 10000 oder mehr.',
    ],
    'opcache_interned' => [
        'title' => 'Der OPcache-String-Puffer ist klein',
        'text' => 'Optional: weniger Speicher für wiederholte Strings. Aktuell :value MB.',
    ],
    'cache_array' => [
        'title' => 'Der Cache überlebt keine Anfrage',
        'text' => 'Der Cache-Treiber ist „array“. Einstellungen, Widgets und kompilierte Daten werden bei jeder Anfrage neu aufgebaut. Nutzen Sie Redis oder Dateien.',
    ],
    'cache_file' => [
        'title' => 'Der Cache liegt in Dateien',
        'text' => 'Das funktioniert, aber Redis ist unter Last deutlich schneller. Installieren Sie Redis auf dem Server (oder fragen Sie den Hoster), dann setzen Sie CACHE_DRIVER=redis und REDIS_HOST oder den Treiber in config/cache.php.',
    ],
    'cache_apcu' => [
        'title' => 'Der Cache liegt in APCu',
        'text' => 'APCu ist Speicher im PHP des Webservers: Der Planer und Konsolenbefehle haben eine eigene Kopie oder keine, daher sieht die Website nicht, was sie zwischenspeichern, und «php flute cache:clear» leert ihn nicht. Nutzen Sie Redis oder Dateien.',
    ],
    'cache_fallback' => [
        'title' => 'Das Cache-Backend ist nicht erreichbar',
        'text' => 'Konfiguriert ist der Treiber „:driver“, aber die Verbindung schlug fehl — Flute ist auf den Datei-Cache ausgewichen. Prüfen Sie, ob :driver läuft und erreichbar ist.',
    ],
    'sapi' => [
        'title' => 'PHP läuft als Apache-Modul',
        'text' => 'mod_php (meist mit prefork) braucht viel Speicher und blockiert Worker. Wechseln Sie zu PHP-FPM mit dem event-MPM für weniger RAM und mehr gleichzeitige Anfragen.',
    ],
    'open_basedir' => [
        'title' => 'open_basedir ist aktiv',
        'text' => 'PHP merkt sich damit keine Dateipfade, und Seiten öffnen sich etwa doppelt so langsam. Liegen auf dem Server nur deine Seiten, schalte es im Hosting-Panel ab oder frag den Support.',
    ],
    'realpath_cache' => [
        'title' => 'Der Pfad-Cache des Dateisystems ist klein',
        'text' => 'Optional: weniger Festplattenzugriffe. Aktuell :value.',
    ],
    'realpath_cache_ttl' => [
        'title' => 'Die Lebensdauer des Pfad-Caches ist kurz',
        'text' => 'Optional: weniger Festplattenzugriffe im Betrieb. Aktuell :value s.',
    ],
    'expose_php' => [
        'title' => 'PHP verrät seine Version',
        'text' => 'Jede Antwort nennt Scannern Ihre PHP-Version.',
    ],
    'display_errors' => [
        'title' => 'Fehler werden Besuchern angezeigt',
        'text' => 'display_errors ist im Betrieb aktiv: Fehlertexte können Pfade, Abfragen und Schlüssel preisgeben. Schalten Sie es aus — die Fehler bleiben in den Logs.',
    ],
    'svg_renderer' => [
        'title' => 'SVG-Logo wurde nicht zu App-Icons',
        'text' => 'ImageMagick auf diesem Server zeichnet SVG ohne librsvg: Verläufe werden schwarz und Konturen verschwinden, daher hat Flute aus dem Logo keine PNG-Icons erzeugt. Installieren Sie den librsvg-Delegate oder laden Sie das Icon als PNG hoch.',
    ],
    'storage_sdk' => [
        'title' => 'Dateien landen nicht in S3',
        'text' => 'Der Speicher ist auf s3 gestellt, aber das AWS SDK für Flysystem fehlt, deshalb legt Flute Dateien auf der lokalen Platte ab. Installieren Sie das Paket im Ordner der Website.',
    ],
    'redis_shared' => [
        'title' => 'Redis ist hier für jedes Konto auf dem Server offen',
        'text' => 'Es antwortet auf :where ohne Passwort, sodass andere Websites auf diesem Server den Cache und die Sitzungen lesen könnten. Flute bleibt bei Dateien, bis Redis ein Passwort oder einen Socket bekommt, den nur die Website öffnen kann.',
    ],
];
