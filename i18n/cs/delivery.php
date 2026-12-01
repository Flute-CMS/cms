<?php

return [
    'section' => 'Doručování stránek',
    'snippet' => 'Úryvek konfigurace: :target',
    'recheck' => 'Zkontrolovat znovu',
    'rechecked' => 'Kontrola doručování dokončena',
    'ioncube_paths' => [
        'title' => 'Nastavení cest ionCube Loaderu',
        'text' => 'Omezte kontrolu Loaderu jen na adresáře obsahující šifrované moduly. Přidejte tento řádek do nastavení PHP pro daný web.',
    ],
    'builtin_server' => [
        'title' => 'Web běží na vestavěném serveru PHP',
        'text' => 'Je určený pro vývoj: jeden požadavek najednou, bez HTTP/2, bez komprese. Pro ostrý web použijte nginx nebo Apache s PHP-FPM, případně FrankenPHP.',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression je zapnuté',
        'text' => 'PHP komprimuje výstup samo, proto Flute ani server stránky nekomprimují, aby nebyly komprimované dvakrát. Vypněte ho a kompresi převezme Flute nebo server.',
    ],
    'unchecked' => [
        'title' => 'Doručování ještě nebylo zkontrolováno',
        'text' => 'Kontrola se spouští sama každých šest hodin, poté co návštěvník dostal stránku. Spusťte ji hned tlačítkem „Zkontrolovat znovu“.',
    ],
    'probe_failed' => [
        'title' => 'Doručování se nepodařilo zkontrolovat',
        'text' => 'Web neodpověděl sám sobě na adrese z nastavení (:reason). Zkontrolujte, že adresa webu je správná a server ji dokáže otevřít.',
    ],
    'probe_status' => [
        'title' => 'Domovská stránka odpověděla kódem :status',
        'text' => 'Kontrola čte domovskou stránku. Dokud neodpovídá 200 (údržba, přesměrování), kompresi a cache nelze zkontrolovat.',
    ],
    'double_compression' => [
        'title' => 'Stránky se komprimují dvakrát',
        'text' => 'Prohlížeč dostane nečitelnou stránku. Komprese je zapnutá v PHP i v serveru nad ním: nechte jednu, vypněte kompresi výstupu v PHP nebo nadbytečný filtr v konfiguraci serveru.',
    ],
    'html_by_server' => [
        'title' => 'Stránky komprimuje server (:encoding)',
        'text' => 'Flute to zjistil a sám je nekomprimuje.',
    ],
    'html_uncompressed' => [
        'title' => 'Stránky odcházejí nekomprimované',
        'text' => 'Každá stránka váží 4–6× víc, než musí. Zapněte kompresi v serveru — Flute to při příští kontrole uvidí a přestane komprimovat sám.',
    ],
    'html_brotli' => [
        'title' => 'Stránky komprimuje PHP (:encoding)',
        'text' => 'Funguje to, ale brotli a zstd jsou o 15–25 % menší a toto PHP pro ně nemá rozšíření. Zapněte je v serveru — Flute to při příští kontrole uvidí a přestane komprimovat sám.',
    ],
    'html_by_php' => [
        'title' => 'Stránky komprimuje PHP (:encoding)',
        'text' => 'Server stránky nekomprimuje, takže to dělá Flute.',
    ],
    'asset_cache' => [
        'title' => 'Styly a skripty se necachují nadlouho',
        'text' => 'Soubor s verzí v adrese (?v=) má nést „public, max-age=31536000, immutable“, ale dostává „:value“. Prohlížeč ho stahuje znovu při každé návštěvě. Obvykle server nečte public/.htaccess nebo hlavičku přepisuje.',
    ],
    'asset_uncompressed' => [
        'title' => 'Styly a skripty odcházejí nekomprimované',
        'text' => 'Soubory přicházejí 3–5× těžší. Zapněte v serveru kompresi statických souborů; Flute už vedle nich drží hotové kopie .br.',
    ],
    'asset_ok' => [
        'title' => 'Styly a skripty jsou komprimované (:encoding) a cachují se na rok',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => 'Styly a skripty se komprimují za běhu (:encoding)',
        'text' => 'Server je komprimuje při každém požadavku, i když vedle leží hotové kopie .br — jsou asi o 30 % lehčí. Nechte souborový server posílat je.',
    ],
    'html_cache_header' => [
        'title' => 'Hlavička cache stránek je nahrazena',
        'text' => 'Flute posílá „no-cache“ s ETag, ale prohlížeč dostane „:value“. Mění ji :edge nebo server — odstraňte tam vlastní pravidlo Cache-Control pro stránky.',
    ],
    'html_etag' => [
        'title' => 'ETag stránky se cestou ztrácí',
        'text' => 'Bez něj se prohlížeč nemůže zeptat „změnilo se to“ a pokaždé stahuje celou stránku. Odstraňuje ho :edge nebo server.',
    ],
    'html_304' => [
        'title' => 'Opakovaný požadavek na stránku nedostane 304',
        'text' => 'ETag dorazí, ale odpověď „nezměněno“ se k prohlížeči nedostane: zachytí ji :edge nebo server.',
    ],
    'html_revalidate' => [
        'title' => 'Stránky se ověřují přes ETag',
        'text' => 'Nezměněná stránka se vrací jako 304 bez těla.',
    ],
    'http2' => [
        'title' => 'Web běží přes HTTP/1.1',
        'text' => 'Přes HTTP/2 se styly, skripty a písma načítají paralelně jedním spojením a fungují 103 Early Hints. Zapněte HTTP/2 spolu s HTTPS.',
    ],
    'hints_103' => [
        'title' => '103 Early Hints jsou zapnuté',
        'text' => 'Zatímco se stránka sestavuje, prohlížeč už stahuje písma a hlavní styly.',
    ],
    'hints_cloudflare' => [
        'title' => 'Zapněte Early Hints v Cloudflare',
        'text' => 'Flute uvádí písma a styly v hlavičce Link a Cloudflare z ní dělá 103 pro další návštěvníky: Speed → Optimization → Content Optimization → Early Hints.',
    ],
    'hints_link' => [
        'title' => 'Písma a styly jsou uvedené v hlavičce Link',
        'text' => 'Proxy nebo CDN před webem je může prohlížeči poslat předem jako 103.',
    ],
    'hints_need_http2' => [
        'title' => 'Early Hints čekají na HTTPS',
        'text' => 'FrankenPHP umí posílat 103, ale prohlížeče ho přijímají jen přes HTTP/2 a HTTP/3 — otevřete web přes https.',
    ],
    'hints_unavailable' => [
        'title' => '103 Early Hints nejsou na tomto serveru dostupné',
        'text' => 'PHP-FPM neumí poslat 103 před odpovědí. Umí to FrankenPHP (i za nginx s early_hints) nebo CDN jako Cloudflare.',
    ],
    'environment' => [
        'title' => 'Web obsluhuje :server, :protocol',
        'text' => 'Flute sám rozhoduje, kdo komprimuje stránky a jak písma a styly odcházejí předem; níže je, co by server mohl dělat ještě lépe.',
    ],
    'environment_edge' => [
        'title' => 'Web obsluhuje :server, :protocol, za :edge',
        'text' => 'Flute sám rozhoduje, kdo komprimuje stránky a jak písma a styly odcházejí předem; níže je, co by server mohl dělat ještě lépe.',
    ],
    'images_no_gd' => [
        'title' => 'Varianty obrázků se nevytvářejí',
        'text' => 'Toto PHP nemá GD s WebP ani AVIF, takže náhledy odcházejí jako originály v plné velikosti. Nainstalujte rozšíření GD (balíček php-gd) a Flute bude lehké kopie vytvářet sám.',
    ],
    'images_no_avif' => [
        'title' => 'Obrázky se zmenšují jen do WebP',
        'text' => 'GD v tomto PHP je sestavené bez AVIF, který je o dalších 20–30 % lehčí než WebP. Je potřeba PHP 8.1+ s GD sestaveným s libavif.',
    ],
    'images_ok' => [
        'title' => 'Varianty obrázků: :formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => 'Do složky variant obrázků nelze zapisovat',
        'text' => 'PHP nemůže ukládat zmenšené kopie do :path, takže návštěvníci dostávají originály. Dejte právo zápisu uživateli, pod kterým běží PHP.',
    ],
    'avif_type' => [
        'title' => 'Server posílá AVIF jako „:type“',
        'text' => 'Prohlížeč takový obrázek nezobrazí. Přidejte typ image/avif do konfigurace serveru.',
    ],
    'variants_cache' => [
        'title' => 'Varianty obrázků se necachují nadlouho',
        'text' => 'Kopie se nikdy nemění (její název nese datum originálu), přesto přichází s „:value“ a prohlížeč si o ni říká znovu. Nechte server číst public/.htaccess nebo hlavičku nastavte sami.',
    ],
    'private_public' => [
        'title' => 'Soukromé soubory jsou otevřené všem: :folders',
        'text' => 'Soukromé soubory a zálohy sdílejí bucket a celý bucket je veřejně čitelný: kdokoli, kdo zná cestu, si je stáhne. Otevřete ke čtení jen assets/ zásadou bucketu níže, nebo dejte soukromým souborům a zálohám vlastní bucket.',
    ],
    'probe_running' => [
        'title' => 'Doručování se kontroluje',
        'text' => 'Kontrola právě běží a trvá pár sekund — obnovte stránku.',
    ],
    'state_unwritable' => [
        'title' => 'Do složky :path nelze zapisovat',
        'text' => 'Flute tam ukládá, co kontrola doručování zjistila. Dokud tam PHP nemůže zapisovat, komprese a cache se nekontrolují.',
    ],
    'assets_unwritable' => [
        'title' => 'Zkompilované styly a skripty nelze uložit',
        'text' => 'Flute je zapisuje spolu s hotovými kopiemi brotli do :path. Udělejte uživatele, pod kterým běží PHP, vlastníkem této složky.',
    ],
    'memory_limit' => [
        'title' => 'Limit paměti PHP je nízký',
        'text' => 'Importy, přehledy a aktualizace se mohou zastavit v půlce. Nyní :value, nastavte 128M nebo víc.',
    ],
    'max_execution_time' => [
        'title' => 'Limit doby běhu je krátký',
        'text' => 'Dlouhé operace (import, záloha, aktualizace) se přeruší. Nyní :value s, nastavte 30 nebo víc.',
    ],
    'upload_max_filesize' => [
        'title' => 'Limit velikosti nahrávání je malý',
        'text' => 'Avatary, bannery a archivy modulů větší než :value nelze nahrát.',
    ],
    'post_max_size' => [
        'title' => 'Limit velikosti POST je malý',
        'text' => 'Velké formuláře a nahrávání se oříznou. Nyní :value.',
    ],
    'performance_mode' => [
        'title' => 'Režim výkonu je vypnutý',
        'text' => 'Zapněte ho v nastavení webu: DI kontejner se zkompiluje a konfigurace i routy se cachují — znatelný zisk u každého požadavku.',
    ],
    'opcache' => [
        'title' => 'OPcache je vypnutý',
        'text' => 'Bez OPcache PHP při každém požadavku znovu kompiluje každý soubor. Je to nejlevnější zrychlení, jaké existuje — zapněte rozšíření.',
    ],
    'jit' => [
        'title' => 'JIT je vypnutý',
        'text' => 'Volitelné: malé zrychlení pro náročné výpočty.',
    ],
    'jit_no_opcache' => [
        'title' => 'JIT není dostupný',
        'text' => 'JIT funguje jen spolu s OPcache a rozšíření není nainstalované.',
    ],
    'opcache_validate' => [
        'title' => 'OPcache kontroluje soubory při každém požadavku',
        'text' => 'PHP při každém požadavku kontroluje změny každého souboru. Vypněte to — Flute sám vymaže cache po uložení a aktualizacích.',
    ],
    'opcache_memory' => [
        'title' => 'Paměť OPcache je malá',
        'text' => 'Při zátěži se cache kódu restartuje a web se zpomalí. Nyní :value MB, nastavte 128 nebo víc.',
    ],
    'opcache_files' => [
        'title' => 'OPcache má málo míst pro soubory',
        'text' => 'Část kódu se necachuje. Nyní :value, nastavte 10000 nebo víc.',
    ],
    'opcache_interned' => [
        'title' => 'Buffer řetězců OPcache je malý',
        'text' => 'Volitelné: méně paměti pro opakované řetězce. Nyní :value MB.',
    ],
    'cache_array' => [
        'title' => 'Cache nepřežije požadavek',
        'text' => 'Ovladač cache je „array“. Nastavení, widgety a zkompilovaná data se sestavují znovu při každém požadavku. Použijte Redis nebo soubory.',
    ],
    'cache_file' => [
        'title' => 'Cache je uložená v souborech',
        'text' => 'Funguje to, ale při zátěži je Redis mnohem rychlejší. Nainstalujte Redis na server (nebo požádejte hosting), pak nastavte CACHE_DRIVER=redis a REDIS_HOST, nebo ovladač v config/cache.php.',
    ],
    'cache_apcu' => [
        'title' => 'Cache je v APCu',
        'text' => 'APCu je paměť uvnitř PHP webového serveru: plánovač a konzolové příkazy mají vlastní kopii nebo žádnou, takže web nevidí, co ukládají do cache, a «php flute cache:clear» ji nevymaže. Použijte Redis nebo soubory.',
    ],
    'cache_fallback' => [
        'title' => 'Úložiště cache je nedostupné',
        'text' => 'Nastavený ovladač je „:driver“, ale připojení selhalo — Flute přešel na souborovou cache. Zkontrolujte, že :driver běží a je dostupný.',
    ],
    'sapi' => [
        'title' => 'PHP běží jako modul Apache',
        'text' => 'mod_php (obvykle s prefork) je náročný na paměť a blokuje workery. Přejděte na PHP-FPM s event MPM pro menší spotřebu RAM a více souběžných požadavků.',
    ],
    'open_basedir' => [
        'title' => 'Je zapnutý open_basedir',
        'text' => 'PHP si s ním nepamatuje cesty k souborům a stránky se otevírají asi dvakrát déle. Pokud jsou na serveru jen vaše weby, vypněte ho v panelu hostingu nebo požádejte podporu.',
    ],
    'realpath_cache' => [
        'title' => 'Cache cest souborového systému je malá',
        'text' => 'Volitelné: méně přístupů na disk. Nyní :value.',
    ],
    'realpath_cache_ttl' => [
        'title' => 'Doba platnosti cache cest je krátká',
        'text' => 'Volitelné: méně přístupů na disk v ostrém provozu. Nyní :value s.',
    ],
    'expose_php' => [
        'title' => 'PHP prozrazuje svou verzi',
        'text' => 'Každá odpověď sděluje skenerům vaši verzi PHP.',
    ],
    'display_errors' => [
        'title' => 'Chyby se zobrazují návštěvníkům',
        'text' => 'display_errors je v ostrém provozu zapnuté: text chyby může prozradit cesty, dotazy a klíče. Vypněte ho — chyby zůstanou v logu.',
    ],
    'svg_renderer' => [
        'title' => 'Logo v SVG se nepřevedlo na ikony',
        'text' => 'ImageMagick na tomto serveru kreslí SVG bez librsvg: přechody vycházejí černé a obrysy mizí, proto Flute z loga nevytvořil ikony PNG. Nainstalujte delegát librsvg, nebo nahrajte ikonu jako PNG.',
    ],
    'storage_sdk' => [
        'title' => 'Soubory se nedostanou do S3',
        'text' => 'Úložiště je nastaveno na s3, ale AWS SDK pro Flysystem není nainstalováno, takže Flute drží soubory na místním disku. Nainstalujte balíček ze složky webu.',
    ],
    'redis_shared' => [
        'title' => 'Redis je tu otevřený všem účtům na serveru',
        'text' => 'Odpovídá na :where bez hesla, takže ostatní weby na tomto serveru by mohly číst cache i relace. Flute zůstane u souborů, dokud Redis nedostane heslo nebo socket, který otevře jen tento web.',
    ],
];
