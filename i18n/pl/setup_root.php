<?php

return [
    'meta' => [
        'title' => 'Strona otwiera się z niewłaściwego folderu',
        'html_lang' => 'pl',
    ],
    'lang' => [
        'label' => 'Język',
        'names' => [
            'en' => 'Angielski',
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
        'exists' => ':label już istnieje i został pozostawiony bez zmian.',
        'no_dir' => 'Brak katalogu: :dir',
        'not_writable' => 'Brak uprawnień do zapisu: :dir',
        'write_failed' => 'Nie udało się zapisać :label',
        'created' => ':label utworzono',
        'runtime_partial' => 'Niektóre katalogi nie zostały utworzone: :list',
        'runtime_detail' => 'utworzono: :created, naprawiono: :fixed',
        'runtime_ok_skip' => 'Wszystkie katalogi robocze już istnieją i można do nich zapisywać',
        'runtime_created' => 'utworzono: :list',
        'runtime_perms' => 'uprawnienia: :list',
        'no_fixes' => 'Nie wybrano żadnych działań.',
        'unknown_fix' => 'Nieznana poprawka: :id',
        'not_implemented' => 'Nie zaimplementowano',
        'skip_suffix' => ' (pominięto)',
        'ok_suffix' => ':id: ok',
        'skip_id' => ':id: pominięto',
        'err_id' => ':id: błąd',
    ],
    'ui' => [
        'h1' => 'Strona otwiera się z niewłaściwego folderu',
        'lead' => 'Serwer WWW udostępnia katalog główny projektu. Powinien udostępniać folder public.',
        'root_label' => 'Katalog główny strony',
        'now' => 'Serwer udostępnia teraz',
        'copy' => 'Kopiuj',
        'check_root_w' => 'katalog główny projektu jest zapisywalny',
        'check_public_w' => 'public/ jest zapisywalny',
        'check_htaccess' => '.htaccess kieruje do public/',
        'universal_btn' => 'Uruchom stronę stąd',
        'universal_d' => 'Strona startuje od razu, bez zmiany ustawień serwera. Zamknięte foldery pozostają zamknięte. Ustawienie public jako katalogu głównego strony to nadal lepsza opcja. Ta strona pozostaje pod ?flute_setup=1.',
        'universal_unsafe' => 'Ten serwer udostępnia pliki z folderu storage każdemu, kto o nie poprosi. Jeśli strona działa stąd, logi i kopie zapasowe mogą zostać pobrane. Ustaw folder public jako katalog główny strony.',
        'bridge_done' => 'Gotowe. Otwieranie strony…',
        'bridge_no_app' => 'Aplikacja nie jest zainstalowana: brakuje vendor lub public/index.php. Najpierw uruchom composer install.',
        'fix_btn' => 'Napraw automatycznie',
        'fix_d' => 'Flute tworzy brakujące pliki w folderze projektu. Istniejące pliki nie są nadpisywane.',
        'restart_d' => 'Zatrzymaj serwer skrótem Ctrl+C i uruchom go ponownie z folderem public.',
        'check_again' => 'Sprawdź ponownie',
        'tools_title' => 'Utwórz pliki pomocnicze',
        'tools_sub' => 'Pliki trafią do folderu projektu. Istniejące pliki nie są nadpisywane, ustawienia serwera nie są zmieniane.',
        'tools_none' => 'Nie ma czego tworzyć: pliki już istnieją lub folder nie jest zapisywalny.',
        'apply_selected' => 'Utwórz wybrane',
        'already' => 'już istnieje',
        'no_perms' => 'brak dostępu do zapisu',
        'select_one' => 'Wybierz co najmniej jeden plik.',
        'applying' => 'Pracuję…',
        'reloading' => 'Przeładowywanie…',
        'request_fail' => 'Żądanie nie powiodło się. Spróbuj ponownie.',
        'done' => 'Gotowe.',
        'error' => 'Coś poszło nie tak.',
        'warn_htaccess' => 'Plik .htaccess w katalogu głównym projektu wskazuje już na public, ale serwer go ignoruje. Włącz mod_rewrite i AllowOverride All albo ustaw public jako katalog główny strony.',
        'warn_ext' => 'Brakuje rozszerzeń PHP: :list. Włącz je w panelu hostingu lub w php.ini.',
        'guide_over' => 'Jak zmienić katalog główny strony',
        'guide_change' => 'Inny serwer',
        'guide_pick' => 'Wybierz serwer',
        'guide_general' => 'Dowolny serwer',
        'g_open' => 'Otwórz ustawienia strony w panelu',
        'g_field' => 'Wpisz tę ścieżkę w :field',
        'g_save' => 'Zapisz i kliknij „Sprawdź ponownie”',
        'g_file' => 'Otwórz ustawienia serwera',
        'g_code' => 'Ustaw folder public jako katalog główny',
        'g_restart' => 'Zrestartuj serwer',
        'g_cli_stop' => 'Zatrzymaj serwer za pomocą Ctrl+C',
        'g_cli_run' => 'Uruchom go z folderem public',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => '.htaccess w katalogu głównym projektu',
            'desc' => 'Dla Apache i LiteSpeed: przekierowuje żądania do public',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'Dla IIS: przekierowuje żądania do public',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'Reguły adresów wewnątrz public',
        ],
        'runtime_dirs' => [
            'label' => 'Foldery robocze',
            'desc' => 'storage i public/uploads, z prawem zapisu',
        ],
        'nginx_snippet' => [
            'label' => 'Przykładowa konfiguracja Nginx',
            'desc' => 'Plik flute.nginx.conf.example. Nie jest stosowany automatycznie',
        ],
        'caddy_snippet' => [
            'label' => 'Przykładowy Caddyfile',
            'desc' => 'Plik flute.Caddyfile.example. Nie jest stosowany automatycznie',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'Dla php -S, gdy nie można ustawić folderu public',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'Najczęściej spotykany; obsługuje .htaccess',
            'restart' => 'Zrestartuj Apache z panelu :stack',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf lub sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server, Menedżer IIS',
            'file' => 'Menedżer IIS → Witryny → Ustawienia podstawowe → Ścieżka fizyczna',
            'restart' => 'iisreset',
        ],
        'caddy' => [
            'label' => 'Caddy',
            'desc' => 'Caddyfile',
            'restart' => 'sudo systemctl reload caddy',
        ],
        'litespeed' => [
            'label' => 'LiteSpeed',
            'desc' => 'Konsola WebAdmin / OpenLiteSpeed',
            'file' => 'WebAdmin → Hosty wirtualne → Ogólne → Katalog główny dokumentów',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'Wbudowany serwer PHP',
            'desc' => 'php -S do lokalnego rozwoju',
            'file' => 'Polecenie uruchomienia (terminal w katalogu głównym projektu)',
            'restart' => 'Zatrzymaj serwer (Ctrl+C) i uruchom ponownie z -t public',
        ],
        'unknown' => [
            'label' => 'Inne',
            'desc' => 'Nieznany lub nie ma go na liście',
            'file' => 'Konfiguracja serwera WWW (host wirtualny)',
            'code' => 'Ustaw katalog główny hosta wirtualnego na:
:path',
            'restart' => 'Zrestartuj serwer WWW po zapisaniu konfiguracji',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker: w pliku compose wskaż serwerowi WWW katalog /public i przebuduj kontener.',
        'openserver' => 'Open Server: domena → katalog główny → ustaw …/public (nie katalog główny CMS).',
        'laragon' => 'Laragon: Menu → Apache/Nginx → sites → Document Root → …/public',
        'xampp' => 'XAMPP: httpd-vhosts.conf → DocumentRoot na …/public + AllowOverride All',
        'wamp' => 'Wamp: Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP: Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Jak w Laravelu: serwer WWW musi udostępniać tylko katalog public, a nie katalog główny projektu.',
            1 => 'W panelu zwykle wystarczy zmienić katalog główny; ręczna edycja nginx/apache rzadko jest potrzebna.',
            2 => 'Po zmianie katalogu głównego zapisz witrynę. Panel sam odbuduje ustawienia serwera.',
        ],
        'php_value' => ':php+ (preferowane 8.3, jeśli dostępne)',
        'generic_name' => 'Panel hostingu',
        'generic_hint' => 'W panelu witryny zmień Document Root / katalog główny na :path',
        'generic_crumbs' => [
            0 => 'Witryny',
            1 => 'twoja domena',
            2 => 'Ustawienia',
        ],
        'generic_root' => 'Document Root (katalog główny)',
        'generic_php' => 'Wersja PHP',
        'generic_ext' => 'Rozszerzenia PHP',
        'generic_notes' => [
            0 => 'Szukaj pola takiego jak Document Root, Katalog witryny, Katalog uruchomieniowy, Ścieżka publiczna.',
            1 => 'Wartość musi kończyć się na /public.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL: sites → witryna → Settings → Site directory → Subdirectory → public',
            'crumbs' => [
                0 => 'Witryny',
                1 => 'twoja domena',
                2 => 'Ustawienia',
                3 => 'Katalog witryny',
            ],
            'root_label' => 'Podkatalog',
            'php_label' => 'PHP → wersja dla witryny',
            'ext_label' => 'PHP → rozszerzenia',
            'notes' => [
                0 => 'Site → Settings → zakładka „Site directory”: ustaw „Subdirectory” na public.',
                1 => 'Site → Settings → zakładka „Backend (PHP, Reverse proxy, etc.)”: handler PHP-FPM i wersja ≥ :php.',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk: Websites & Domains → domena → Hosting Settings → Document root → :path',
            'crumbs' => [
                0 => 'Websites & Domains',
                1 => 'domena',
                2 => 'Hosting & DNS',
                3 => 'Hosting Settings',
            ],
            'root_label' => 'Document root',
            'php_label' => 'Wersja PHP',
            'ext_label' => 'Ustawienia / rozszerzenia PHP',
            'notes' => [
                0 => 'Hosting Settings → Document root: wybierz katalog public (lub wpisz …/public).',
                1 => 'PHP: „FPM application served by nginx” (lub Apache+FPM) i wersja ≥ :php.',
                2 => 'Nie ustawiaj open_basedir tak wąsko, żeby odcinał storage/ i vendor/.',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel: Domains → domena → Document Root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'twoja domena / subdomena',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Select PHP Version (MultiPHP / CloudLinux Selector)',
            'ext_label' => 'Rozszerzenia w Select PHP Version',
            'notes' => [
                0 => 'Domains → ołówek przy Document Root → ustaw …/public (nie katalog główny CMS w public_html).',
                1 => 'Jeśli główna domena nie może zmienić katalogu głównego, umieść CMS nad public_html i przypisz public_html = public albo użyj subdomeny z Document Root = …/public.',
                2 => 'Select PHP Version → Extensions: włącz wymagane moduły; unikaj przestarzałego PHP 7.',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin: Domain Setup → Document Root → :path',
            'crumbs' => [
                0 => 'Account Manager',
                1 => 'Domain Setup',
                2 => 'domena',
            ],
            'root_label' => 'Document Root / ścieżka public_html',
            'php_label' => 'PHP Version Selector',
            'ext_label' => 'Rozszerzenia PHP (CustomBuild / PHP Settings)',
            'notes' => [
                0 => 'Najlepiej utwórz domenę/subdomenę z Document Root już ustawionym na …/public.',
                1 => 'PHP-FPM + wersja ≥ :php w PHP Settings.',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager: WWW → Domeny WWW → Katalog → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'Domeny WWW',
                2 => 'domena',
                3 => 'Edytuj',
            ],
            'root_label' => 'Katalog domowy / Katalog',
            'php_label' => 'Wersja PHP / tryb (PHP-FPM)',
            'ext_label' => 'Ustawienia PHP → moduły',
            'notes' => [
                0 => 'Jak w poradnikach Laravela dla ISPmanager: katalog strony = public, tryb PHP = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'Przy tworzeniu domeny od razu ustaw …/public jako katalog domowy.',
                2 => 'Composer/CLI w razie potrzeby uruchamiaj z katalogu głównego projektu (poziom wyżej niż public).',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP: Web → Edytuj → Własny katalog dokumentów → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domena',
                2 => 'Edytuj',
            ],
            'root_label' => 'Własny katalog dokumentów / Document Root',
            'php_label' => 'Szablon backendu / wersja PHP',
            'ext_label' => 'Moduły PHP',
            'notes' => [
                0 => 'Edytuj domenę → włącz Własny katalog dokumentów → Katalog = public (lub pełna ścieżka …/public).',
                1 => 'Backend: PHP-FPM ≥ :php.',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP: Web → Edytuj domenę → Document Root → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domena',
                2 => 'Edytuj',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Wersja PHP / szablon',
            'ext_label' => 'Moduły PHP',
            'notes' => [
                0 => 'Ustaw Document Root na …/public i zapisz. Ustawienia serwera zaktualizują się same.',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel: Strona → Ustawienia → Katalog uruchomieniowy / katalog strony → public',
            'crumbs' => [
                0 => 'Strona',
                1 => 'Ustawienia',
                2 => 'Katalog strony',
            ],
            'root_label' => 'Katalog strony + katalog uruchomieniowy',
            'php_label' => 'Wersja PHP',
            'ext_label' => 'App Store / rozszerzenia PHP',
            'notes' => [
                0 => 'Katalog strony = katalog główny CMS; katalog uruchomieniowy = /public (typowy schemat Laravela w aaPanel).',
                1 => 'Możesz też ustawić katalog strony bezpośrednio na …/public.',
                2 => 'Software Store → PHP → zainstaluj rozszerzenia: intl, fileinfo, pdo, zip, gmp, bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel: Strony → Zarządzaj → Zmień katalog główny → :path',
            'crumbs' => [
                0 => 'Strony',
                1 => 'Lista stron',
                2 => 'Zarządzaj',
                3 => 'Rewrite / Ścieżka',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Wersja PHP (Select PHP)',
            'ext_label' => 'Rozszerzenia PHP (LiteSpeed / lsphp)',
            'notes' => [
                0 => 'Zarządzaj → zmień Document Root na …/public.',
                1 => 'Select PHP → lsphp ≥ :php.',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel: Strony → Katalog główny → :path',
            'crumbs' => [
                0 => 'Strony',
                1 => 'strona',
                2 => 'Ustawienia',
            ],
            'root_label' => 'Katalog główny',
            'php_label' => 'Wersja PHP',
            'ext_label' => 'Rozszerzenia PHP',
            'notes' => [
                0 => 'Katalog główny = …/public (CloudPanel sam tworzy vhost).',
                1 => 'Wersja PHP ≥ :php z wymaganymi rozszerzeniami w ustawieniach strony.',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig: Strony → Strona → Katalog dokumentów → :path',
            'crumbs' => [
                0 => 'Strony',
                1 => 'Strona',
                2 => 'Opcje / Podstawowe',
            ],
            'root_label' => 'Katalog główny dokumentów',
            'php_label' => 'Wersja PHP / PHP-FPM',
            'ext_label' => 'Ustawienia PHP',
            'notes' => [
                0 => 'Katalog główny dokumentów → …/public, PHP-FPM włączone. Bez edycji konfiguracji.',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP: Domeny → Katalog główny dokumentów → :path',
            'crumbs' => [
                0 => 'Domeny',
                1 => 'Lista domen',
                2 => 'Edytuj',
            ],
            'root_label' => 'Katalog główny dokumentów',
            'php_label' => 'Selektor PHP',
            'ext_label' => 'Moduły PHP',
            'notes' => [
                0 => 'Katalog główny dokumentów → …/public, Selektor PHP ≥ :php.',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin: Konfiguruj witrynę → Katalog główny dokumentów → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'Usługi',
                2 => 'Konfiguruj witrynę',
            ],
            'root_label' => 'Katalog główny dokumentów',
            'php_label' => 'Wersja PHP / Tryb wykonania',
            'ext_label' => 'Konfiguracja PHP',
            'notes' => [
                0 => 'Konfiguruj witrynę → Katalog główny dokumentów = …/public; tryb PHP-FPM.',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud: Aplikacja webowa → Ścieżka publiczna → public',
            'crumbs' => [
                0 => 'Aplikacje webowe',
                1 => 'app',
                2 => 'Ustawienia',
            ],
            'root_label' => 'Ścieżka publiczna',
            'php_label' => 'Wersja PHP',
            'ext_label' => 'Rozszerzenia PHP',
            'notes' => [
                0 => 'Jak Laravel na RunCloud: katalog główny aplikacji = katalog główny CMS, Ścieżka publiczna = public.',
                1 => 'Nie zostawiaj katalogu głównego dokumentów w katalogu głównym repozytorium bez ścieżki publicznej.',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot: Aplikacje → folder publiczny → public',
            'crumbs' => [
                0 => 'Aplikacje',
                1 => 'app',
                2 => 'Ustawienia',
            ],
            'root_label' => 'Katalog główny aplikacji / folder publiczny',
            'php_label' => 'Wersja PHP',
            'ext_label' => 'Rozszerzenia PHP',
            'notes' => [
                0 => 'Folder publiczny = public (standard dla aplikacji w stylu Laravel).',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor: Domeny → Katalog główny dokumentów → :path',
            'crumbs' => [
                0 => 'Domeny',
                1 => 'domena',
                2 => 'Ustawienia',
            ],
            'root_label' => 'Katalog główny dokumentów',
            'php_label' => 'Konfiguracja PHP',
            'ext_label' => 'Rozszerzenia PHP',
            'notes' => [
                0 => 'Katalog główny dokumentów = …/public.',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP: WWW → Katalog główny dokumentów → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'domena',
                2 => 'Ustawienia',
            ],
            'root_label' => 'Katalog główny dokumentów',
            'php_label' => 'Wersja PHP',
            'ext_label' => 'Moduły PHP',
            'notes' => [
                0 => 'Katalog główny dokumentów = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Pomoc',
        'nav_check' => 'Sprawdzanie serwera',
        'nav_diag' => 'Diagnostyka',
        'nav_docs' => 'Dokumentacja',
        'nav_community' => 'Społeczność',
        'nav_support' => 'Kontakt z pomocą techniczną',
        'help_title' => 'Potrzebujesz pomocy?',
        'help_text' => 'Jeśli ten przewodnik nie pomógł, skontaktuj się z pomocą techniczną.',
        'help_btn' => 'Skontaktuj się z pomocą techniczną',
        'crumb_docs' => 'Dokumentacja',
        'crumb_root' => 'Katalog główny',
        'tag_shared' => 'Hosting współdzielony',
        'tag_vhost' => 'Host wirtualny',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Środowisko lokalne',
        'tag_container' => 'Kontener',
        'qa_title' => 'Szybkie działania',
        'qa_fix' => 'Automatyczna naprawa',
        'qa_fix_d' => 'Flute spróbuje utworzyć pliki pomocnicze w projekcie',
        'qa_guide' => 'Przewodnik krok po kroku',
        'qa_guide_d' => 'Szczegółowe kroki ze zrzutami ekranu',
        'qa_copy' => 'Kopiuj wiadomość',
        'qa_copy_d' => 'Dla pomocy technicznej hostingu / zespołu IT',
        'pick_title' => 'Wybierz typ serwera',
        'pick_sub' => 'Przewodnik dostosuje się do używanego panelu lub stosu.',
        'pick_hint' => 'Nie wiesz, co wybrać?',
        'pick_auto' => 'Wykryj automatycznie',
        'checklist_title' => 'Lista kontrolna katalogu głównego',
        'checklist_sub' => 'Wykonaj kroki po kolei. Około 2–3 minut.',
        'checklist_note' => 'Po zapisaniu zmian serwer może potrzebować kilku sekund, aby je zastosować.',
        'status_done' => 'Gotowe',
        'status_fail' => 'Wymaga uwagi',
        'status_progress' => 'W toku',
        'status_wait' => 'Oczekiwanie',
        'back_hub' => 'Wszystkie serwery',
        'step_n' => 'Krok :n z :total',
        'finish' => 'Zakończ i sprawdź stronę',
        'tip_path' => 'Ścieżka musi kończyć się na public:',
        'php_hint' => '8.2+',
        'shot_login_title' => 'Zaloguj się do :panel',
        'shot_root_title' => 'Ustaw katalog główny na public',
        'shot_save_title' => 'Zapisz zmiany',
        'shot_save_d' => 'Kliknij Zapisz i poczekaj kilka sekund.',
        'shot_check_title' => 'Otwórz swoją stronę',
        'shot_check_d' => 'Ta strona konfiguracji powinna zniknąć, jeśli katalog główny jest poprawny.',
        'check' => [
            1 => [
                't' => 'Wykryj serwer',
                'd' => 'Wykryto typ serwera',
            ],
            2 => [
                't' => 'Pobierz ścieżkę',
                'd' => 'ścieżka public jest gotowa do skopiowania',
            ],
            3 => [
                't' => 'Otwórz panel hostingu',
                'd' => 'Zaloguj się i otwórz ustawienia strony',
            ],
            4 => [
                't' => 'Zmień katalog główny',
                'd' => 'Wskaż folder public',
            ],
            5 => [
                't' => 'Zapisz zmiany',
                'd' => 'Kliknij Zapisz w panelu',
            ],
            6 => [
                't' => 'Zweryfikuj stronę',
                'd' => 'Odśwież i potwierdź, że strona działa',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Zaloguj się do panelu',
                    'd' => 'Otwórz panel sterowania hostingiem w przeglądarce.',
                ],
                2 => [
                    't' => 'Otwórz Domeny / Strony',
                    'd' => 'Znajdź sekcję z listą stron lub domen.',
                ],
                3 => [
                    't' => 'Otwórz domenę',
                    'd' => 'Wybierz domenę i kliknij Zarządzaj / Edytuj / Ustawienia.',
                ],
                4 => [
                    't' => 'Zmień katalog główny',
                    'd' => 'Ustaw folder główny na :path',
                ],
                5 => [
                    't' => 'Zapisz zmiany',
                    'd' => 'Kliknij Zapisz i poczekaj kilka sekund.',
                ],
                6 => [
                    't' => 'Sprawdź stronę',
                    'd' => 'Wróć tutaj i kliknij „Sprawdź ponownie”. Ta strona powinna zniknąć.',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'Zaloguj się do cPanel',
                    'd' => 'Otwórz panel cPanel u swojego hostingu.',
                ],
                2 => [
                    't' => 'Przejdź do Domeny',
                    'd' => 'Znajdź Domeny (lub Domeny dodatkowe / Subdomeny).',
                ],
                3 => [
                    't' => 'Otwórz domenę',
                    'd' => 'Na liście kliknij Zarządzaj obok swojej domeny.',
                ],
                4 => [
                    't' => 'Zmień katalog główny',
                    'd' => 'Ustaw katalog główny na :path (musi kończyć się na public).',
                ],
                5 => [
                    't' => 'Zapisz',
                    'd' => 'Zapisz ustawienia domeny.',
                ],
                6 => [
                    't' => 'Zweryfikuj',
                    'd' => 'Odśwież stronę. Ta strona błędu powinna zniknąć.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'Zaloguj się do ISPmanager',
                    'd' => 'Otwórz ISPmanager w przeglądarce.',
                ],
                2 => [
                    't' => 'WWW → Domeny WWW',
                    'd' => 'Otwórz listę stron internetowych.',
                ],
                3 => [
                    't' => 'Edytuj domenę',
                    'd' => 'Wybierz domenę i otwórz ustawienia.',
                ],
                4 => [
                    't' => 'Katalog domowy',
                    'd' => 'Ustaw katalog strony na :path',
                ],
                5 => [
                    't' => 'Zapisz',
                    'd' => 'Zapisz i zastosuj zmiany.',
                ],
                6 => [
                    't' => 'Zweryfikuj',
                    'd' => 'Odśwież stronę i potwierdź, że działa.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Zaloguj się do Plesk',
                    'd' => 'Otwórz panel Plesk.',
                ],
                2 => [
                    't' => 'Strony i domeny',
                    'd' => 'Otwórz listę domen.',
                ],
                3 => [
                    't' => 'Ustawienia hostingu',
                    'd' => 'Otwórz Ustawienia hostingu dla domeny.',
                ],
                4 => [
                    't' => 'Katalog główny',
                    'd' => 'Ustaw katalog główny na :path',
                ],
                5 => [
                    't' => 'Zastosuj / OK',
                    'd' => 'Zapisz ustawienia hostingu.',
                ],
                6 => [
                    't' => 'Zweryfikuj',
                    'd' => 'Odśwież stronę.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'Zaloguj się do FASTPANEL',
                    'd' => 'Otwórz FASTPANEL w przeglądarce.',
                ],
                2 => [
                    't' => 'Strony',
                    'd' => 'Otwórz listę stron.',
                ],
                3 => [
                    't' => 'Ustawienia strony',
                    'd' => 'Otwórz Ustawienia → Podstawowe dla strony.',
                ],
                4 => [
                    't' => 'Katalog główny',
                    'd' => 'Ustaw „Document root / Корневая директория” na :path',
                ],
                5 => [
                    't' => 'Zapisz',
                    'd' => 'Zapisz ustawienia strony.',
                ],
                6 => [
                    't' => 'Zweryfikuj',
                    'd' => 'Odśwież stronę.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'Zaloguj się do DirectAdmin',
                    'd' => 'Otwórz DirectAdmin.',
                ],
                2 => [
                    't' => 'Konfiguracja domeny',
                    'd' => 'Otwórz Menedżer konta → Konfiguracja domeny.',
                ],
                3 => [
                    't' => 'Wybierz domenę',
                    'd' => 'Otwórz domenę, którą chcesz naprawić.',
                ],
                4 => [
                    't' => 'Katalog główny',
                    'd' => 'Wskaż katalog główny jako :path',
                ],
                5 => [
                    't' => 'Zapisz',
                    'd' => 'Zapisz ustawienia domeny.',
                ],
                6 => [
                    't' => 'Sprawdź',
                    'd' => 'Przeładuj stronę.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Otwórz konfigurację Apache',
                    'd' => 'Edytuj host wirtualny (httpd.conf / sites-available).',
                ],
                2 => [
                    't' => 'Znajdź DocumentRoot',
                    'd' => 'Zlokalizuj DocumentRoot i Directory dla tej strony.',
                ],
                3 => [
                    't' => 'Ustaw ścieżkę na public',
                    'd' => 'DocumentRoot musi wynosić :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Ustaw AllowOverride All dla tego Directory, jeśli używasz .htaccess.',
                ],
                5 => [
                    't' => 'Zrestartuj Apache',
                    'd' => 'Zrestartuj lub przeładuj Apache.',
                ],
                6 => [
                    't' => 'Sprawdź',
                    'd' => 'Przeładuj stronę w przeglądarce.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'Otwórz konfigurację nginx',
                    'd' => 'Edytuj blok server dla tej strony.',
                ],
                2 => [
                    't' => 'Znajdź root',
                    'd' => 'Zlokalizuj dyrektywę root.',
                ],
                3 => [
                    't' => 'Ustaw root na public',
                    'd' => 'root musi wynosić :path',
                ],
                4 => [
                    't' => 'Lokalizacja PHP',
                    'd' => 'Utrzymaj fastcgi SCRIPT_FILENAME wskazujące na public index.php.',
                ],
                5 => [
                    't' => 'Przeładuj nginx',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Sprawdź',
                    'd' => 'Przeładuj stronę.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'Otwórz Menedżera IIS',
                    'd' => 'Uruchom Internet Information Services Manager.',
                ],
                2 => [
                    't' => 'Wybierz witrynę',
                    'd' => 'Wybierz swoją witrynę w sekcji Sites.',
                ],
                3 => [
                    't' => 'Ustawienia podstawowe',
                    'd' => 'Otwórz Ustawienia podstawowe → Ścieżka fizyczna.',
                ],
                4 => [
                    't' => 'Ustaw ścieżkę fizyczną',
                    'd' => 'Wskaż :path',
                ],
                5 => [
                    't' => 'Zastosuj',
                    'd' => 'Zapisz i w razie potrzeby uruchom iisreset.',
                ],
                6 => [
                    't' => 'Sprawdź',
                    'd' => 'Przeładuj stronę.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Otwórz Laragon',
                    'd' => 'Otwórz aplikację Laragon z zasobnika systemowego.',
                ],
                2 => [
                    't' => 'Sites / Menu',
                    'd' => 'Otwórz Apache/Nginx → sites lub menu projektu.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Ustaw Document Root na folder public.',
                ],
                4 => [
                    't' => 'Ścieżka',
                    'd' => 'Użyj :path',
                ],
                5 => [
                    't' => 'Przeładuj usługi',
                    'd' => 'Przeładuj Apache/Nginx z Laragon.',
                ],
                6 => [
                    't' => 'Sprawdź',
                    'd' => 'Otwórz ponownie adres URL strony.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'Otwórz OpenServer',
                    'd' => 'Otwórz panel sterowania Open Server.',
                ],
                2 => [
                    't' => 'Domeny',
                    'd' => 'Otwórz ustawienia domen dla tego projektu.',
                ],
                3 => [
                    't' => 'Folder główny',
                    'd' => 'Ustaw folder główny strony.',
                ],
                4 => [
                    't' => 'Użyj public',
                    'd' => 'Root musi wynosić :path',
                ],
                5 => [
                    't' => 'Zapisz i zrestartuj',
                    'd' => 'Zapisz i uruchom ponownie moduły serwera.',
                ],
                6 => [
                    't' => 'Sprawdź',
                    'd' => 'Odśwież stronę.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'Otwórz konfigurację XAMPP',
                    'd' => 'Edytuj httpd-vhosts.conf (lub użyj interfejsu vhostów).',
                ],
                2 => [
                    't' => 'Znajdź vhost',
                    'd' => 'Znajdź VirtualHost dla tej strony.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'Ustaw DocumentRoot na :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All wewnątrz Directory.',
                ],
                5 => [
                    't' => 'Uruchom ponownie Apache',
                    'd' => 'Uruchom ponownie Apache z panelu sterowania XAMPP.',
                ],
                6 => [
                    't' => 'Sprawdź',
                    'd' => 'Odśwież stronę.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'Otwórz konfigurację compose / obrazu',
                    'd' => 'Znajdź miejsce, w którym ustawiany jest katalog główny serwera WWW.',
                ],
                2 => [
                    't' => 'Wskaż public',
                    'd' => 'Zamontuj lub ustaw katalog główny na katalog public.',
                ],
                3 => [
                    't' => 'Ścieżka',
                    'd' => 'Wewnątrz kontenera to zwykle /var/www/html/public lub :path',
                ],
                4 => [
                    't' => 'Przebuduj / odtwórz',
                    'd' => 'Odtwórz kontener, aby zmiana została zastosowana.',
                ],
                5 => [
                    't' => 'Sprawdź logi',
                    'd' => 'Upewnij się, że nginx/apache uruchamia się bez błędów.',
                ],
                6 => [
                    't' => 'Sprawdź',
                    'd' => 'Otwórz adres URL strony.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Otwórz terminal',
                    'd' => 'Przejdź (cd) do folderu projektu (tam, gdzie jest ten index.php).',
                ],
                2 => [
                    't' => 'Uruchom z -t public',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'Nie serwuj katalogu głównego projektu',
                    'd' => 'Bez -t public zobaczysz tę stronę błędu.',
                ],
                4 => [
                    't' => 'Opcjonalny router',
                    'd' => 'W razie potrzeby: php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'Otwórz adres URL',
                    'd' => 'Odwiedź http://127.0.0.1:8080',
                ],
                6 => [
                    't' => 'Sprawdź',
                    'd' => 'Ta strona konfiguracji nie powinna się pojawić.',
                ],
            ],
        ],
    ],
];
