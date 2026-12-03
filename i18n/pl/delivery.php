<?php

return [
    'section' => 'Dostarczanie stron',
    'snippet' => 'Fragment konfiguracji: :target',
    'recheck' => 'Sprawdź ponownie',
    'rechecked' => 'Sprawdzanie dostarczania zakończone',
    'ioncube_paths' => [
        'title' => 'Ustaw ścieżki ionCube Loader',
        'text' => 'Ogranicz sprawdzanie Loadera do katalogów z zaszyfrowanymi modułami. Dodaj tę linię do ustawień PHP dla witryny.',
    ],
    'builtin_server' => [
        'title' => 'Strona działa na wbudowanym serwerze PHP',
        'text' => 'Jest do developmentu: jedno żądanie naraz, bez HTTP/2, bez kompresji. Na działającą stronę użyj nginx lub Apache z PHP-FPM albo FrankenPHP.',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression jest włączone',
        'text' => 'PHP samo kompresuje wyjście, więc Flute i serwer nie ruszają stron, żeby nie kompresować ich dwa razy. Wyłącz je, a kompresję przejmie Flute lub serwer.',
    ],
    'unchecked' => [
        'title' => 'Dostarczanie nie było jeszcze sprawdzane',
        'text' => 'Sprawdzanie uruchamia się samo co sześć godzin, po tym jak odwiedzający dostał stronę. Uruchom je teraz przyciskiem „Sprawdź ponownie”.',
    ],
    'probe_failed' => [
        'title' => 'Nie udało się sprawdzić dostarczania',
        'text' => 'Strona nie odpowiedziała sama sobie pod adresem z ustawień (:reason). Sprawdź, czy adres strony jest poprawny i serwer może go otworzyć.',
    ],
    'probe_status' => [
        'title' => 'Strona główna odpowiedziała kodem :status',
        'text' => 'Sprawdzanie czyta stronę główną. Dopóki nie odpowiada 200 (przerwa techniczna, przekierowanie), kompresji i cache nie da się sprawdzić.',
    ],
    'double_compression' => [
        'title' => 'Strony są kompresowane dwa razy',
        'text' => 'Przeglądarka dostaje nieczytelną stronę. Kompresja jest włączona i w PHP, i w serwerze ponad nim: zostaw jedną — wyłącz kompresję wyjścia w PHP albo dodatkowy filtr w konfiguracji serwera.',
    ],
    'html_by_server' => [
        'title' => 'Serwer kompresuje strony (:encoding)',
        'text' => 'Flute to zauważył i sam ich nie kompresuje.',
    ],
    'html_uncompressed' => [
        'title' => 'Strony wychodzą bez kompresji',
        'text' => 'Każda strona waży 4–6 razy więcej, niż trzeba. Włącz kompresję w serwerze — Flute zobaczy to przy następnym sprawdzeniu i przestanie kompresować sam.',
    ],
    'html_brotli' => [
        'title' => 'PHP kompresuje strony (:encoding)',
        'text' => 'Działa, ale brotli i zstd są o 15–25% mniejsze, a to PHP nie ma dla nich rozszerzenia. Włącz je w serwerze — Flute zobaczy to przy następnym sprawdzeniu i przestanie kompresować sam.',
    ],
    'html_by_php' => [
        'title' => 'PHP kompresuje strony (:encoding)',
        'text' => 'Serwer nie kompresuje stron, więc robi to Flute.',
    ],
    'asset_cache' => [
        'title' => 'Style i skrypty nie są cache’owane na długo',
        'text' => 'Plik z wersją w adresie (?v=) powinien mieć „public, max-age=31536000, immutable”, a dostaje „:value”. Przeglądarka pobiera go od nowa przy każdej wizycie. Zwykle serwer nie czyta public/.htaccess albo nadpisuje nagłówek.',
    ],
    'asset_uncompressed' => [
        'title' => 'Style i skrypty wychodzą bez kompresji',
        'text' => 'Pliki docierają 3–5 razy cięższe. Włącz w serwerze kompresję plików statycznych; Flute już trzyma obok gotowe kopie .br.',
    ],
    'asset_ok' => [
        'title' => 'Style i skrypty są skompresowane (:encoding) i cache’owane na rok',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => 'Style i skrypty są kompresowane w locie (:encoding)',
        'text' => 'Serwer kompresuje je przy każdym żądaniu, choć obok leżą gotowe kopie .br — są o ok. 30% lżejsze. Niech serwer plików wysyła je.',
    ],
    'html_cache_header' => [
        'title' => 'Nagłówek cache stron jest podmieniany',
        'text' => 'Flute wysyła „no-cache” z ETag, a przeglądarka dostaje „:value”. Zmienia go :edge lub serwer — usuń tam własną regułę Cache-Control dla stron.',
    ],
    'html_etag' => [
        'title' => 'ETag strony gubi się po drodze',
        'text' => 'Bez niego przeglądarka nie może zapytać „czy się zmieniło” i za każdym razem pobiera całą stronę. Usuwa go :edge lub serwer.',
    ],
    'html_304' => [
        'title' => 'Ponowne żądanie strony nie dostaje 304',
        'text' => 'ETag dociera, ale odpowiedź „nie zmieniono” nie dochodzi do przeglądarki: przechwytuje ją :edge lub serwer.',
    ],
    'html_revalidate' => [
        'title' => 'Strony są weryfikowane przez ETag',
        'text' => 'Niezmieniona strona wraca jako 304 bez treści.',
    ],
    'http2' => [
        'title' => 'Strona działa przez HTTP/1.1',
        'text' => 'Przez HTTP/2 style, skrypty i czcionki ładują się równolegle jednym połączeniem, a 103 Early Hints działają. Włącz HTTP/2 razem z HTTPS.',
    ],
    'hints_103' => [
        'title' => '103 Early Hints są włączone',
        'text' => 'Zanim strona się zbuduje, przeglądarka już pobiera czcionki i główne style.',
    ],
    'hints_cloudflare' => [
        'title' => 'Włącz Early Hints w Cloudflare',
        'text' => 'Flute wymienia czcionki i style w nagłówku Link, a Cloudflare zamienia go na 103 dla kolejnych odwiedzających: Speed → Optimization → Content Optimization → Early Hints.',
    ],
    'hints_link' => [
        'title' => 'Czcionki i style są zadeklarowane w nagłówku Link',
        'text' => 'Proxy lub CDN przed stroną może wysłać je przeglądarce wcześniej jako 103.',
    ],
    'hints_need_http2' => [
        'title' => 'Early Hints czekają na HTTPS',
        'text' => 'FrankenPHP potrafi wysłać 103, ale przeglądarki przyjmują je tylko przez HTTP/2 i HTTP/3 — otwórz stronę przez https.',
    ],
    'hints_unavailable' => [
        'title' => '103 Early Hints nie są dostępne na tym serwerze',
        'text' => 'PHP-FPM nie potrafi wysłać 103 przed odpowiedzią. Potrafi to FrankenPHP (także za nginx z early_hints) lub CDN taki jak Cloudflare.',
    ],
    'environment' => [
        'title' => 'Stronę obsługuje :server, :protocol',
        'text' => 'Flute sam decyduje, kto kompresuje strony i jak czcionki i style wychodzą wcześniej; poniżej jest to, co serwer mógłby jeszcze robić lepiej.',
    ],
    'environment_edge' => [
        'title' => 'Stronę obsługuje :server, :protocol, za :edge',
        'text' => 'Flute sam decyduje, kto kompresuje strony i jak czcionki i style wychodzą wcześniej; poniżej jest to, co serwer mógłby jeszcze robić lepiej.',
    ],
    'images_no_gd' => [
        'title' => 'Warianty obrazów nie są tworzone',
        'text' => 'To PHP nie ma GD z WebP ani AVIF, więc miniatury wychodzą jako pełnowymiarowe oryginały. Zainstaluj rozszerzenie GD (pakiet php-gd), a Flute sam będzie robić lekkie kopie.',
    ],
    'images_no_avif' => [
        'title' => 'Obrazy są zmniejszane tylko do WebP',
        'text' => 'GD w tym PHP jest zbudowane bez AVIF, który jest o kolejne 20–30% lżejszy od WebP. Potrzebne jest PHP 8.1+ z GD zbudowanym z libavif.',
    ],
    'images_ok' => [
        'title' => 'Warianty obrazów: :formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => 'Folder wariantów obrazów nie jest zapisywalny',
        'text' => 'PHP nie może zapisywać zmniejszonych kopii w :path, więc odwiedzający dostają oryginały. Daj prawo zapisu użytkownikowi, na którym działa PHP.',
    ],
    'avif_type' => [
        'title' => 'Serwer wysyła AVIF jako „:type”',
        'text' => 'Przeglądarka nie pokaże takiego obrazu. Dodaj typ image/avif do konfiguracji serwera.',
    ],
    'variants_cache' => [
        'title' => 'Warianty obrazów nie są cache’owane na długo',
        'text' => 'Kopia nigdy się nie zmienia (jej nazwa zawiera datę oryginału), a mimo to przychodzi z „:value” i przeglądarka prosi o nią ponownie. Pozwól serwerowi czytać public/.htaccess albo ustaw nagłówek sam.',
    ],
    'private_public' => [
        'title' => 'Pliki prywatne są otwarte dla wszystkich: :folders',
        'text' => 'Pliki prywatne i kopie zapasowe leżą we wspólnym buckecie, a cały bucket jest publicznie czytelny: każdy, kto zna ścieżkę, może je pobrać. Otwórz do odczytu tylko assets/ poniższą polityką bucketu albo daj plikom prywatnym i kopiom osobny bucket.',
    ],
    'probe_running' => [
        'title' => 'Dostarczanie jest sprawdzane',
        'text' => 'Sprawdzanie trwa właśnie teraz i zajmuje kilka sekund — odśwież stronę.',
    ],
    'state_unwritable' => [
        'title' => 'Folder :path nie jest zapisywalny',
        'text' => 'Flute trzyma tam wynik sprawdzania dostarczania. Dopóki PHP nie może tam pisać, kompresja i cache nie są sprawdzane.',
    ],
    'assets_unwritable' => [
        'title' => 'Nie można zapisać skompilowanych stylów i skryptów',
        'text' => 'Flute zapisuje je razem z gotowymi kopiami brotli w :path. Ustaw użytkownika, na którym działa PHP, jako właściciela tego folderu.',
    ],
    'memory_limit' => [
        'title' => 'Limit pamięci PHP jest niski',
        'text' => 'Importy, raporty i aktualizacje mogą zatrzymać się w połowie. Teraz :value, ustaw 128M lub więcej.',
    ],
    'max_execution_time' => [
        'title' => 'Limit czasu wykonania jest krótki',
        'text' => 'Długie operacje (import, kopia zapasowa, aktualizacja) są przerywane. Teraz :value s, ustaw 30 lub więcej.',
    ],
    'upload_max_filesize' => [
        'title' => 'Limit rozmiaru przesyłanych plików jest mały',
        'text' => 'Awatarów, banerów i archiwów modułów większych niż :value nie da się przesłać.',
    ],
    'post_max_size' => [
        'title' => 'Limit rozmiaru POST jest mały',
        'text' => 'Duże formularze i przesyłane pliki są obcinane. Teraz :value.',
    ],
    'performance_mode' => [
        'title' => 'Tryb wydajności jest wyłączony',
        'text' => 'Włącz go w ustawieniach strony: kontener DI jest kompilowany, a konfiguracja i trasy cache’owane — wyraźny zysk przy każdym żądaniu.',
    ],
    'opcache' => [
        'title' => 'OPcache jest wyłączony',
        'text' => 'Bez OPcache PHP kompiluje każdy plik od nowa przy każdym żądaniu. To najtańsze przyspieszenie, jakie istnieje — włącz rozszerzenie.',
    ],
    'jit' => [
        'title' => 'JIT jest wyłączony',
        'text' => 'Opcjonalnie: niewielkie przyspieszenie przy ciężkich obliczeniach.',
    ],
    'jit_no_opcache' => [
        'title' => 'JIT jest niedostępny',
        'text' => 'JIT działa tylko razem z OPcache, a rozszerzenie nie jest zainstalowane.',
    ],
    'opcache_validate' => [
        'title' => 'OPcache sprawdza pliki przy każdym żądaniu',
        'text' => 'PHP przy każdym żądaniu sprawdza każdy plik pod kątem zmian. Wyłącz to — Flute sam czyści cache po zapisach i aktualizacjach.',
    ],
    'opcache_memory' => [
        'title' => 'Pamięć OPcache jest mała',
        'text' => 'Pod obciążeniem cache kodu się restartuje i strona zwalnia. Teraz :value MB, ustaw 128 lub więcej.',
    ],
    'opcache_files' => [
        'title' => 'OPcache ma mało miejsc na pliki',
        'text' => 'Część kodu nie jest cache’owana. Teraz :value, ustaw 10000 lub więcej.',
    ],
    'opcache_interned' => [
        'title' => 'Bufor napisów OPcache jest mały',
        'text' => 'Opcjonalnie: mniej pamięci na powtarzające się napisy. Teraz :value MB.',
    ],
    'cache_array' => [
        'title' => 'Cache nie przetrwa żądania',
        'text' => 'Sterownik cache to „array”. Ustawienia, widżety i skompilowane dane są budowane od nowa przy każdym żądaniu. Użyj Redis lub plików.',
    ],
    'cache_file' => [
        'title' => 'Cache jest trzymany w plikach',
        'text' => 'Działa, ale pod obciążeniem Redis jest dużo szybszy. Zainstaluj Redis na serwerze (lub poproś hosting), potem ustaw CACHE_DRIVER=redis i REDIS_HOST albo sterownik w config/cache.php.',
    ],
    'cache_apcu' => [
        'title' => 'Cache jest w APCu',
        'text' => 'APCu to pamięć wewnątrz PHP serwera WWW: harmonogram i polecenia konsoli mają własną kopię albo żadnej, więc strona nie widzi tego, co one zapisują w cache, a «php flute cache:clear» go nie czyści. Użyj Redis albo plików.',
    ],
    'cache_fallback' => [
        'title' => 'Backend cache jest nieosiągalny',
        'text' => 'Skonfigurowany sterownik to „:driver”, ale połączenie się nie udało — Flute przeszedł na cache w plikach. Sprawdź, czy :driver działa i jest osiągalny.',
    ],
    'sapi' => [
        'title' => 'PHP działa jako moduł Apache',
        'text' => 'mod_php (zwykle z prefork) zużywa dużo pamięci i blokuje workery. Przejdź na PHP-FPM z MPM event — mniej RAM i więcej równoczesnych żądań.',
    ],
    'open_basedir' => [
        'title' => 'open_basedir jest włączony',
        'text' => 'PHP nie zapamiętuje wtedy ścieżek plików i strony otwierają się mniej więcej dwa razy dłużej. Jeśli na serwerze są tylko Twoje strony, wyłącz go w panelu hostingu lub poproś o to pomoc techniczną.',
    ],
    'realpath_cache' => [
        'title' => 'Cache ścieżek systemu plików jest mały',
        'text' => 'Opcjonalnie: mniej odwołań do dysku. Teraz :value.',
    ],
    'realpath_cache_ttl' => [
        'title' => 'Czas życia cache ścieżek jest krótki',
        'text' => 'Opcjonalnie: mniej odwołań do dysku na produkcji. Teraz :value s.',
    ],
    'expose_php' => [
        'title' => 'PHP ujawnia swoją wersję',
        'text' => 'Każda odpowiedź podaje skanerom twoją wersję PHP.',
    ],
    'display_errors' => [
        'title' => 'Błędy są pokazywane odwiedzającym',
        'text' => 'display_errors jest włączone na produkcji: treść błędu może ujawnić ścieżki, zapytania i klucze. Wyłącz je — błędy zostaną w logach.',
    ],
    'svg_renderer' => [
        'title' => 'Logo SVG nie stało się ikonami',
        'text' => 'ImageMagick na tym serwerze rysuje SVG bez librsvg: gradienty wychodzą czarne, a obrysy znikają, więc Flute nie utworzył z logo ikon PNG. Zainstaluj delegat librsvg albo prześlij ikonę jako PNG.',
    ],
    'storage_sdk' => [
        'title' => 'Pliki nie trafiają do S3',
        'text' => 'Dysk przechowywania to s3, ale AWS SDK dla Flysystem nie jest zainstalowany, więc Flute trzyma pliki na dysku lokalnym. Zainstaluj pakiet z folderu strony.',
    ],
    'redis_shared' => [
        'title' => 'Redis jest tu otwarty dla każdego konta na serwerze',
        'text' => 'Odpowiada na :where bez hasła, więc inne strony na tym serwerze mogłyby czytać cache i sesje. Flute zostaje przy plikach, dopóki Redis nie dostanie hasła albo socketu, który może otworzyć tylko ta strona.',
    ],
];
