<?php

return [
    'section' => 'Sidleverans',
    'snippet' => 'Konfigurationsutdrag: :target',
    'recheck' => 'Kontrollera igen',
    'rechecked' => 'Leveranskontrollen är klar',
    'ioncube_paths' => [
        'title' => 'Ange sökvägarna för ionCube Loader',
        'text' => 'Begränsa Loader-kontrollen till kataloger som innehåller krypterade moduler. Lägg till denna rad i PHP-inställningarna för webbplatsen.',
    ],
    'builtin_server' => [
        'title' => 'Webbplatsen körs på den inbyggda PHP-servern',
        'text' => 'Den är till för utveckling: en begäran i taget, ingen HTTP/2, ingen komprimering. För en skarp webbplats, använd nginx eller Apache med PHP-FPM, eller FrankenPHP.',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression är på',
        'text' => 'PHP komprimerar utdata själv, så Flute och servern låter sidorna vara för att inte komprimera dem två gånger. Stäng av det så tar Flute eller servern över.',
    ],
    'unchecked' => [
        'title' => 'Leveransen har inte kontrollerats än',
        'text' => 'Kontrollen körs av sig själv var sjätte timme, efter att en besökare fått sidan. Kör den nu med ”Kontrollera igen”.',
    ],
    'probe_failed' => [
        'title' => 'Det gick inte att kontrollera leveransen',
        'text' => 'Webbplatsen svarade inte sig själv på adressen i inställningarna (:reason). Kontrollera att webbplatsens adress stämmer och att servern kan öppna den.',
    ],
    'probe_status' => [
        'title' => 'Startsidan svarade :status',
        'text' => 'Kontrollen läser startsidan. Så länge den inte svarar 200 (underhåll, omdirigering) går det inte att kontrollera komprimering och cache.',
    ],
    'double_compression' => [
        'title' => 'Sidorna komprimeras två gånger',
        'text' => 'Webbläsaren får en oläslig sida. Komprimeringen är på både i PHP och i servern ovanpå: behåll en, stäng av utdatakomprimeringen i PHP eller det extra filtret i serverkonfigurationen.',
    ],
    'html_by_server' => [
        'title' => 'Servern komprimerar sidorna (:encoding)',
        'text' => 'Flute har märkt det och komprimerar dem inte själv.',
    ],
    'html_uncompressed' => [
        'title' => 'Sidorna skickas okomprimerade',
        'text' => 'Varje sida väger 4–6 gånger mer än den behöver. Slå på komprimering i servern — Flute ser det vid nästa kontroll och slutar komprimera själv.',
    ],
    'html_brotli' => [
        'title' => 'PHP komprimerar sidorna (:encoding)',
        'text' => 'Det fungerar, men brotli och zstd är 15–25 % mindre, och den här PHP saknar tillägg för dem. Slå på dem i servern — Flute ser det vid nästa kontroll och slutar komprimera själv.',
    ],
    'html_by_php' => [
        'title' => 'PHP komprimerar sidorna (:encoding)',
        'text' => 'Servern komprimerar inte sidorna, så Flute gör det.',
    ],
    'asset_cache' => [
        'title' => 'Stilar och skript cachas inte länge',
        'text' => 'En fil med version i adressen (?v=) ska ha ”public, max-age=31536000, immutable”, men får ”:value”. Webbläsaren laddar ner den igen vid varje besök. Oftast läser servern inte public/.htaccess eller skriver över headern.',
    ],
    'asset_uncompressed' => [
        'title' => 'Stilar och skript skickas okomprimerade',
        'text' => 'Filerna kommer fram 3–5 gånger tyngre. Slå på komprimering av statiska filer i servern; Flute har redan färdiga .br-kopior bredvid dem.',
    ],
    'asset_ok' => [
        'title' => 'Stilar och skript är komprimerade (:encoding) och cachas i ett år',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => 'Stilar och skript komprimeras i farten (:encoding)',
        'text' => 'Servern komprimerar dem vid varje förfrågan fast färdiga .br-kopior ligger bredvid – de är cirka 30 % lättare. Låt filservern skicka dem.',
    ],
    'html_cache_header' => [
        'title' => 'Sidornas cacheheader ersätts',
        'text' => 'Flute skickar ”no-cache” med en ETag, men webbläsaren får ”:value”. :edge eller servern ändrar den — ta bort dess egen Cache-Control-regel för sidor.',
    ],
    'html_etag' => [
        'title' => 'Sidans ETag försvinner på vägen',
        'text' => 'Utan den kan webbläsaren inte fråga ”har den ändrats” och laddar ner hela sidan varje gång. :edge eller servern tar bort den.',
    ],
    'html_304' => [
        'title' => 'En upprepad sidbegäran får inte 304',
        'text' => 'ETag kommer fram, men svaret ”inte ändrad” når inte webbläsaren: :edge eller servern fångar upp det.',
    ],
    'html_revalidate' => [
        'title' => 'Sidorna valideras om via ETag',
        'text' => 'En oförändrad sida kommer tillbaka som 304 utan innehåll.',
    ],
    'http2' => [
        'title' => 'Webbplatsen körs över HTTP/1.1',
        'text' => 'Över HTTP/2 laddas stilar, skript och typsnitt parallellt över en anslutning, och 103 Early Hints fungerar. Slå på HTTP/2 tillsammans med HTTPS.',
    ],
    'hints_103' => [
        'title' => '103 Early Hints är på',
        'text' => 'Medan sidan byggs laddar webbläsaren redan ner typsnitten och de viktigaste stilarna.',
    ],
    'hints_cloudflare' => [
        'title' => 'Slå på Early Hints i Cloudflare',
        'text' => 'Flute anger typsnitt och stilar i Link-headern, och Cloudflare gör om den till en 103 för nästa besökare: Speed → Optimization → Content Optimization → Early Hints.',
    ],
    'hints_link' => [
        'title' => 'Typsnitt och stilar anges i Link-headern',
        'text' => 'En proxy eller CDN framför webbplatsen kan skicka dem tidigt till webbläsaren som en 103.',
    ],
    'hints_need_http2' => [
        'title' => 'Early Hints väntar på HTTPS',
        'text' => 'FrankenPHP kan skicka 103, men webbläsare tar bara emot det över HTTP/2 och HTTP/3 — öppna webbplatsen över https.',
    ],
    'hints_unavailable' => [
        'title' => '103 Early Hints finns inte på den här servern',
        'text' => 'PHP-FPM kan inte skicka en 103 före svaret. Det kan FrankenPHP (även bakom nginx med early_hints) eller en CDN som Cloudflare.',
    ],
    'environment' => [
        'title' => 'Webbplatsen levereras av :server, :protocol',
        'text' => 'Flute avgör själv vem som komprimerar sidorna och hur typsnitt och stilar skickas tidigt; nedan står vad servern fortfarande kunde göra bättre.',
    ],
    'environment_edge' => [
        'title' => 'Webbplatsen levereras av :server, :protocol, bakom :edge',
        'text' => 'Flute avgör själv vem som komprimerar sidorna och hur typsnitt och stilar skickas tidigt; nedan står vad servern fortfarande kunde göra bättre.',
    ],
    'images_no_gd' => [
        'title' => 'Bildvarianter skapas inte',
        'text' => 'Den här PHP saknar GD med WebP eller AVIF, så miniatyrer skickas som original i full storlek. Installera GD-tillägget (paketet php-gd) så gör Flute lätta kopior själv.',
    ],
    'images_no_avif' => [
        'title' => 'Bilder skalas bara om till WebP',
        'text' => 'GD i den här PHP är byggd utan AVIF, som är ytterligare 20–30 % lättare än WebP. Det kräver PHP 8.1+ med GD byggt mot libavif.',
    ],
    'images_ok' => [
        'title' => 'Bildvarianter: :formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => 'Mappen för bildvarianter är inte skrivbar',
        'text' => 'PHP kan inte lägga nedskalade kopior i :path, så besökarna får originalen. Ge användaren som PHP körs som skrivrätt.',
    ],
    'avif_type' => [
        'title' => 'Servern skickar AVIF som ”:type”',
        'text' => 'Webbläsaren visar inte en sådan bild. Lägg till typen image/avif i serverkonfigurationen.',
    ],
    'variants_cache' => [
        'title' => 'Bildvarianter cachas inte länge',
        'text' => 'En kopia ändras aldrig (dess namn innehåller originalets datum), ändå kommer den med ”:value” och webbläsaren frågar efter den igen. Låt servern läsa public/.htaccess eller sätt headern själv.',
    ],
    'private_public' => [
        'title' => 'Privata filer är öppna för alla: :folders',
        'text' => 'Privata filer och säkerhetskopior delar bucket, och hela bucketen är läsbar för alla: den som känner till en sökväg kan ladda ner dem. Öppna bara assets/ med bucket-policyn nedan, eller ge privata filer och säkerhetskopior en egen bucket.',
    ],
    'probe_running' => [
        'title' => 'Leveransen kontrolleras',
        'text' => 'Kontrollen pågår just nu och tar några sekunder — ladda om sidan.',
    ],
    'state_unwritable' => [
        'title' => 'Mappen :path är inte skrivbar',
        'text' => 'Flute sparar där vad leveranskontrollen hittade. Tills PHP kan skriva där kontrolleras inte komprimering och cache.',
    ],
    'assets_unwritable' => [
        'title' => 'Kompilerade stilar och skript kan inte sparas',
        'text' => 'Flute skriver dem, med färdiga brotli-kopior, under :path. Gör användaren som PHP körs som till ägare av mappen.',
    ],
    'memory_limit' => [
        'title' => 'Minnesgränsen för PHP är låg',
        'text' => 'Importer, rapporter och uppdateringar kan stanna halvvägs. Nu :value, sätt 128M eller mer.',
    ],
    'max_execution_time' => [
        'title' => 'Tidsgränsen för körning är kort',
        'text' => 'Långa åtgärder (import, säkerhetskopia, uppdatering) avbryts. Nu :value s, sätt 30 eller mer.',
    ],
    'upload_max_filesize' => [
        'title' => 'Gränsen för uppladdningsstorlek är liten',
        'text' => 'Avatarer, banners och modularkiv större än :value kan inte laddas upp.',
    ],
    'post_max_size' => [
        'title' => 'Gränsen för POST-storlek är liten',
        'text' => 'Stora formulär och uppladdningar kapas. Nu :value.',
    ],
    'performance_mode' => [
        'title' => 'Prestandaläget är av',
        'text' => 'Slå på det i webbplatsens inställningar: DI-containern kompileras och konfiguration och rutter cachas — en mätbar vinst vid varje begäran.',
    ],
    'opcache' => [
        'title' => 'OPcache är av',
        'text' => 'Utan OPcache kompilerar PHP om varje fil vid varje begäran. Det är den billigaste uppsnabbning som finns — aktivera tillägget.',
    ],
    'jit' => [
        'title' => 'JIT är av',
        'text' => 'Valfritt: en liten uppsnabbning för tunga beräkningar.',
    ],
    'jit_no_opcache' => [
        'title' => 'JIT är inte tillgängligt',
        'text' => 'JIT fungerar bara tillsammans med OPcache, och tillägget är inte installerat.',
    ],
    'opcache_validate' => [
        'title' => 'OPcache kontrollerar filerna vid varje begäran',
        'text' => 'PHP kontrollerar varje fil efter ändringar vid varje begäran. Stäng av det — Flute nollställer cachen själv efter sparningar och uppdateringar.',
    ],
    'opcache_memory' => [
        'title' => 'OPcache har lite minne',
        'text' => 'Under belastning startar kodcachen om och webbplatsen blir långsammare. Nu :value MB, sätt 128 eller mer.',
    ],
    'opcache_files' => [
        'title' => 'OPcache har få filplatser',
        'text' => 'En del av koden cachas inte. Nu :value, sätt 10000 eller mer.',
    ],
    'opcache_interned' => [
        'title' => 'OPcache-bufferten för strängar är liten',
        'text' => 'Valfritt: mindre minne för upprepade strängar. Nu :value MB.',
    ],
    'cache_array' => [
        'title' => 'Cachen överlever inte en begäran',
        'text' => 'Cachedrivrutinen är ”array”. Inställningar, widgetar och kompilerade data byggs om vid varje begäran. Använd Redis eller filer.',
    ],
    'cache_file' => [
        'title' => 'Cachen sparas i filer',
        'text' => 'Det fungerar, men Redis är mycket snabbare under belastning. Installera Redis på servern (eller fråga webbhotellet), sätt sedan CACHE_DRIVER=redis och REDIS_HOST, eller drivrutinen i config/cache.php.',
    ],
    'cache_apcu' => [
        'title' => 'Cachen ligger i APCu',
        'text' => 'APCu är minne inuti webbserverns PHP: schemaläggaren och konsolkommandon har en egen kopia eller ingen, så webbplatsen ser inte det de cachar och «php flute cache:clear» tömmer den inte. Använd Redis eller filer.',
    ],
    'cache_fallback' => [
        'title' => 'Cachebackenden går inte att nå',
        'text' => 'Den inställda drivrutinen är ”:driver”, men anslutningen misslyckades — Flute föll tillbaka på filcachen. Kontrollera att :driver körs och går att nå.',
    ],
    'sapi' => [
        'title' => 'PHP körs som Apache-modul',
        'text' => 'mod_php (oftast med prefork) drar mycket minne och blockerar arbetsprocesser. Byt till PHP-FPM med event-MPM för mindre RAM och fler samtidiga begäranden.',
    ],
    'open_basedir' => [
        'title' => 'open_basedir är på',
        'text' => 'Med den minns PHP inte filsökvägar, och sidor tar ungefär dubbelt så lång tid att öppna. Om servern bara har dina sajter kan du stänga av den i webbhotellets panel eller be supporten.',
    ],
    'realpath_cache' => [
        'title' => 'Filsystemets sökvägscache är liten',
        'text' => 'Valfritt: färre diskuppslag. Nu :value.',
    ],
    'realpath_cache_ttl' => [
        'title' => 'Sökvägscachens livslängd är kort',
        'text' => 'Valfritt: färre diskuppslag i drift. Nu :value s.',
    ],
    'expose_php' => [
        'title' => 'PHP visar sin version',
        'text' => 'Varje svar talar om din PHP-version för skannrar.',
    ],
    'display_errors' => [
        'title' => 'Fel visas för besökare',
        'text' => 'display_errors är på i drift: feltexten kan avslöja sökvägar, frågor och nycklar. Stäng av det — felen finns kvar i loggarna.',
    ],
    'svg_renderer' => [
        'title' => 'SVG-logotypen blev inga appikoner',
        'text' => 'ImageMagick på den här servern ritar SVG utan librsvg: övertoningar blir svarta och konturer försvinner, så Flute skapade inga PNG-ikoner av logotypen. Installera librsvg-delegaten eller ladda upp ikonen som PNG.',
    ],
    'storage_sdk' => [
        'title' => 'Filerna hamnar inte i S3',
        'text' => 'Lagringsdisken är s3, men AWS SDK för Flysystem är inte installerat, så Flute sparar filerna på den lokala disken. Installera paketet från webbplatsens mapp.',
    ],
    'redis_shared' => [
        'title' => 'Redis här är öppen för alla konton på servern',
        'text' => 'Den svarar på :where utan lösenord, så andra webbplatser på servern kan läsa cachen och sessionerna. Flute behåller filer tills Redis får ett lösenord eller en socket som bara webbplatsen kan öppna.',
    ],
];
