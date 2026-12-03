<?php

return [
    'locked' => 'Strona jest już zainstalowana, ale jej ustawienia zostały nadpisane. Przywróć folder config z kopii zapasowej. Aby zainstalować stronę od nowa, usuń plik storage/.installed.',
    'title' => 'Instalacja Flute',
    'error_back' => 'Powrót do konfiguracji',
    'requirements' => [
        'installed' => 'zainstalowane',
        'not_installed' => 'niezainstalowane',
        'writable' => 'z prawem zapisu',
        'not_writable' => 'bez prawa zapisu',
    ],
    'common' => [
        'next' => 'Dalej',
        'back' => 'Wstecz',
        'change' => 'Zmień',
        'copy' => 'Kopiuj',
        'language' => 'Język instalacji',
        'checking' => 'Sprawdzamy',
        'lost' => 'Serwer nie odpowiedział. Sprawdź połączenie i spróbuj ponownie.',
        'skip' => 'Pomiń',
    ],
    'lang' => [
        'title' => 'Wybierz język',
    ],
    'host' => [
        'title' => 'Gdzie działa witryna',
        'lead' => 'Pokażemy, gdzie kliknąć w Twoim panelu.',
        'detected' => 'To wygląda na :panel. Jeśli nie, wybierz swój.',
        'own_hint' => 'bez panelu, dostęp przez SSH',
        'unsure' => 'Nie masz pewności? Link do panelu znajdziesz w e-mailu od hostingu.',
        'label' => 'Hosting',
    ],
    'check' => [
        'extensions' => 'Rozszerzenia: :passed z :total',
        'folders' => 'Foldery na pliki',
        'title' => 'Serwer wymaga poprawek',
        'lead' => 'Zaliczono :passed z :total testów. Bez pozostałych witryna się nie uruchomi.',
        'again' => 'Sprawdź ponownie',
        'still' => 'Jeszcze nie naprawiono. Jeśli przed chwilą zmieniono ustawienia, poczekaj minutę: hosting stosuje je z opóźnieniem.',
        'guide' => 'Jak włączyć rozszerzenie PHP',
        'advice_title' => 'Serwer jest gotowy i może działać szybciej',
        'advice_lead' => 'Nic z tego nie wstrzymuje instalacji. Popraw, co się da, póki panel hostingu jest otwarty, albo kontynuuj.',
        'advice_more' => 'Warto też poprawić — to nie wstrzymuje instalacji:',
        'advice_later' => 'Po instalacji panel administracyjny sprawdzi też kompresję i cache na działającej stronie i zachowa tę listę w „O systemie”.',
        'speed_guide' => 'Gdzie przyspieszyć stronę',
        'ext' => [
            'title' => 'Rozszerzenie PHP „:name” nie jest włączone',
            'text' => 'Włącza się je w ustawieniach PHP na hostingu.',
        ],
        'php' => [
            'title' => 'Wymagany jest PHP :name lub nowszy',
            'text' => 'Witryna działa teraz na PHP :current. Wersję zmienia się w ustawieniach witryny na hostingu.',
        ],
        'dir' => [
            'title' => 'Brak prawa zapisu w folderze „:name”',
            'text' => 'Witryna zapisuje tam pliki. Ustaw właścicielem tego folderu użytkownika, na którym działa witryna.',
        ],
    ],
    'db' => [
        'title' => 'Podłącz bazę danych',
        'lead' => 'Witryna przechowuje w niej graczy, zakupy i ustawienia. Bazę utworzysz w panelu hostingu w minutę.',
        'kind' => 'Typ bazy',
        'name' => 'Nazwa bazy',
        'user' => 'Użytkownik bazy',
        'password' => 'Hasło do bazy',
        'password_ph' => 'Wklej hasło — sprawdzimy je sami',
        'owner_password' => 'Hasło konta właściciela',
        'host' => 'Serwer bazy',
        'port' => 'Port',
        'busy' => 'Sprawdzamy połączenie',
        'saved' => 'Baza jest już podłączona. Nie trzeba wpisywać hasła ponownie.',
        'guide' => 'Skąd wziąć te dane',
        'guide_note' => 'Nie masz dostępu do panelu? Te same dane hosting wysyła e-mailem po utworzeniu bazy.',
        'prefix_note' => 'Panel dodaje „:prefix” na początku nazwy bazy i użytkownika — wpisz je w całości.',
        'ok' => [
            'empty' => 'Połączono: :server, baza jest pusta.',
            'used' => 'Połączono: :server. W bazie są już tabele (:count) — witryna doda swoje obok.',
            'missing' => 'Połączono: :server. Bazy „:database” jeszcze nie ma — utworzymy ją podczas instalacji.',
        ],
        'err' => [
            'name' => 'Nazwa bazy może zawierać tylko litery łacińskie, cyfry i znak podkreślenia.',
            'name_empty' => 'Podaj nazwę bazy.',
            'user_empty' => 'Podaj użytkownika bazy.',
            'host' => 'Adres serwera bazy zawiera zbędne znaki. Zwykle jest to localhost.',
            'port' => 'Port to liczba: zwykle 3306 dla MySQL i 5432 dla PostgreSQL.',
            'driver' => 'Na serwerze nie jest włączone rozszerzenie PHP „:driver”. Bez niego witryna nie połączy się z taką bazą.',
            'denied' => 'Użytkownik lub hasło są nieprawidłowe. Sprawdź je w panelu hostingu, w sekcji baz danych.',
            'unreachable' => 'Serwer bazy nie odpowiada. Sprawdź adres i port: najczęściej to localhost i 3306.',
            'no_access' => 'Hasło jest poprawne, ale użytkownik nie ma dostępu do bazy „:database”. Nadaj mu go w panelu hostingu.',
            'cannot_create' => 'Bazy „:database” nie ma, a ten użytkownik nie może jej utworzyć. Utwórz ją w panelu hostingu i spróbuj ponownie.',
            'old' => ':server :current jest za stary. Wymagana jest wersja :required lub nowsza.',
            'taken' => 'W tej bazie jest już zainstalowana witryna Flute. Wybierz pustą bazę albo usuń z niej stare tabele.',
            'unknown' => 'Nie udało się połączyć z bazą. Sprawdź adres serwera, nazwę bazy, użytkownika i hasło.',
        ],
    ],
    'you' => [
        'title' => 'Ty i Twoja witryna',
        'lead' => 'Na to konto będziesz się logować jako właściciel.',
        'email' => 'E-mail',
        'password' => 'Hasło',
        'password_ph' => 'Co najmniej 8 znaków',
        'generate' => 'Wygeneruj',
        'site' => 'Nazwa witryny',
        'site_ph' => 'Na przykład Arena Community',
        'login' => 'Login',
        'url' => 'Adres witryny',
        'timezone' => 'Strefa czasowa',
        'language' => 'Język witryny',
        'key_ok' => 'Klucz został zapisany. Witryna połączy się po zakończeniu instalacji.',
        'key_bad' => 'Klucz nie zadziałał. Skopiuj go jeszcze raz ze swojego konta na flute-cms.com.',
        'preview' => 'Szkic Twojej witryny. Uzupełnia się w miarę odpowiedzi.',
        'owner' => 'właściciel',
        'err' => [
            'email' => 'Sprawdź e-mail: w adresie jest błąd.',
            'login' => 'Login to od 6 do 20 liter łacińskich, cyfr, kropek, myślników lub znaków podkreślenia.',
            'password' => 'Hasło musi mieć co najmniej 8 znaków.',
            'name' => 'Podaj nazwę witryny, do 100 znaków.',
            'url' => 'Adres witryny musi zaczynać się od http:// lub https://.',
            'timezone' => 'Nie udało się ustalić strefy czasowej.',
            'owner' => 'Konto właściciela już istnieje. Wpisz jego hasło, aby kontynuować instalację.',
        ],
    ],
    'game' => [
        'title' => 'W co gra Twoja społeczność',
        'lead' => 'Przygotujemy gotowy wygląd i strony pod tę grę. Możesz je później zmienić.',
        'database' => 'Baza danych',
        'owner' => 'Właściciel',
        'install' => 'Zainstaluj',
        'welcome' => 'Społeczność :game',
        'none' => 'Nie ma gotowych zestawów. Witryna zainstaluje się czysta, a wygląd ustawisz w Studio.',
    ],
    'key' => [
        'title' => 'Klucz Flute',
        'lead' => 'Klucz z konta na flute-cms.com odblokowuje aktualizacje silnika i katalog modułów. Możesz pominąć ten krok i dodać klucz później, w panelu administracyjnym.',
        'label' => 'Klucz',
        'mods_title' => 'Co zainstalować razem z witryną',
        'mods_wait' => 'Wpisz klucz — pokażemy moduły, które można zainstalować od razu.',
        'mods_lead' => 'Zaznaczone moduły zainstalują się zaraz po stronie.',
        'mods_none' => 'Katalog modułów jest teraz niedostępny. Moduły możesz zainstalować później, w panelu administracyjnym.',
        'mods_later' => 'Klucz jest podłączony. Moduły zainstalujesz w panelu administratora, w sekcji „Rozszerzenia”.',
        'mods_recommended' => 'Polecane dla Twojej gry',
    ],
    'server' => [
        'title' => 'Dodaj serwer gry',
        'lead' => 'Witryna pokaże jego status, mapę i graczy. Możesz pominąć ten krok i dodać serwer później.',
        'address' => 'Adres serwera',
        'map' => 'Mapa',
        'players' => 'Gracze',
        'card_wait' => 'Tutaj pojawi się Twój serwer',
        'online' => 'Serwer odpowiada: :name.',
        'offline' => 'Serwer nie odpowiedział. Dodamy go mimo to — adres i port poprawisz w panelu administracyjnym.',
        'bad' => 'Adres wygląda tak: 1.2.3.4:27015 albo play.example.com.',
    ],
    'steam' => [
        'title' => 'Logowanie przez Steam',
        'lead' => 'Gracze będą mogli logować się przez Steam, a Ty połączysz swoje konto zaraz po instalacji. Potrzebny jest do tego klucz Steam Web API, który jest bezpłatny. Możesz pominąć ten krok.',
        'label' => 'Klucz Steam Web API',
        'get' => 'Pobierz klucz na stronie Steam',
        'domain' => 'W polu „Domain Name” wpisz :host.',
        'ok' => 'Klucz ma poprawny format. Steam sprawdzi go przy pierwszym logowaniu.',
        'bad' => 'Klucz Steam to 32 znaki: cyfry i litery od A do F.',
    ],
    'cron' => [
        'title' => 'Włącz zadania w tle',
        'lead' => 'Bez nich nie są wysyłane e-maile ani powiadomienia, nie instalują się aktualizacje i nie dzieje się nic odłożonego w czasie: zakupy nie wygasają, eksport danych się nie uruchamia. Dodaj w harmonogramie hostingu zadanie uruchamiane co minutę.',
        'guide' => 'Gdzie dodać zadanie',
        'waiting' => 'Czekamy na pierwsze uruchomienie. Zwykle trwa to do minuty.',
        'ok' => 'Zadania w tle działają.',
        'later' => 'Możesz przejść dalej i włączyć je później — panel administracyjny o tym przypomni.',
        'skip' => 'Zrobię to później',
        'added' => 'Instalator dodał już zadanie do harmonogramu w panelu, nie musisz nic robić. Uruchamia się raz na minutę.',
    ],
    'connect' => [
        'via' => 'Przez :panel',
        'manual' => 'Zrobię to ręcznie',
        'lead' => 'Instalator sam utworzy bazę i doda zadania w tle. Potrzebuje do tego logowania do Twojego panelu.',
        'address' => 'Adres panelu',
        'site' => 'Witryna',
        'pick' => 'W panelu jest kilka witryn. Wybierz tę, którą instalujesz, i kliknij ponownie.',
        'no_sites' => 'Panel nie pokazał żadnej witryny dla tego logowania.',
        'login' => 'Login do panelu',
        'secret' => 'Hasło do panelu',
        'hint_hestia' => 'Potrzebny jest administrator panelu. Zamiast hasła możesz podać klucz dostępu.',
        'hint_plesk' => 'Bazę utworzy każdy użytkownik Plesk; zadanie i rozszerzenia doda tylko administrator serwera. Zamiast hasła możesz podać klucz API.',
        'guide' => 'Co zrobi instalator',
        'steps' => 'Utworzy bazę i jej użytkownika z silnym hasłem.
Doda w harmonogramie zadanie uruchamiane co minutę.
Sam wpisze tutaj dane bazy — niczego nie trzeba przepisywać.',
        'note' => 'Dane logowania są używane raz i nigdzie nie są zapisywane.',
        'go' => 'Utwórz bazę',
        'busy' => 'Tworzymy bazę w panelu…',
        'made' => 'Baza „:name” została utworzona przez :panel.',
        'made_cron' => 'Zadania w tle też zostały dodane.',
        'ext_via' => 'Włącz przez :panel',
        'ext_go' => 'Włącz rozszerzenia',
        'ext_busy' => 'Panel instaluje rozszerzenia. Zwykle trwa to mniej niż minutę; strona odświeży się sama.',
        'ext_left' => 'Panel nie ma tych rozszerzeń: :names. Włącz je według instrukcji po prawej.',
        'err' => [
            'auth' => 'Panel nie przyjął loginu lub hasła.',
            'address' => 'Instalator łączy się tylko z panelem na tym samym serwerze. Podaj 127.0.0.1 z portem panelu, na przykład 127.0.0.1:8888.',
            'unreachable' => 'Panel nie odpowiada na tym serwerze. Wykonaj ten krok samodzielnie — instrukcja jest po prawej.',
            'rights' => 'Panel nie pozwala na to temu użytkownikowi. Zaloguj się jako administrator serwera albo wykonaj ten krok samodzielnie.',
            'limit' => 'W Twoim planie w panelu skończył się limit baz lub zadań.',
            'exists' => 'Baza o tej nazwie już istnieje. Utwórz ją samodzielnie pod inną nazwą.',
            'twofa' => 'Panel wymaga kodu przy logowaniu, a instalator nie potrafi się tak zalogować. Wykonaj ten krok samodzielnie.',
            'hestia_blocked' => 'HestiaCP nie przyjmuje żądań z samego serwera. Wykonaj na nim jako root: v-add-sys-api-ip 127.0.0.1 — i kliknij ponownie.',
            'hestia_off' => 'API w HestiaCP jest wyłączone. Włącz je: „Server settings”, „System”, „API”.',
            'unknown' => 'Panel odpowiedział błędem. Wykonaj ten krok samodzielnie — instrukcja jest po prawej.',
        ],
    ],
    'run' => [
        'title' => 'Instalujemy',
        'lead' => 'Zwykle trwa to mniej niż minutę. Jeśli coś przerwie instalację, otwórz tę stronę ponownie — wznowimy od tego samego miejsca.',
        'database' => 'Podłączamy bazę danych',
        'schema' => 'Przygotowujemy bazę danych',
        'tables' => 'Tworzymy tabele i role',
        'account' => 'Tworzymy Twoje konto i witrynę',
        'starter' => 'Przygotowujemy strony i wygląd',
        'extras' => 'Dodajemy serwer i logowanie przez Steam',
        'finish' => 'Sprawdzamy, czy wszystko działa',
        'failed' => 'Instalacja się zatrzymała',
        'retry' => 'Spróbuj ponownie',
        'fix' => 'Popraw odpowiedzi',
        'building' => 'Budujemy witrynę.',
        'slow' => 'Nadal trwa, minęło :time.',
        'err' => [
            'unknown' => 'Nie ma takiego etapu instalacji.',
            'order' => 'Najpierw musi się zakończyć poprzedni etap. Odśwież stronę.',
            'database' => 'Nie udało się zapisać połączenia z bazą. Sprawdź, czy folder config ma prawo zapisu.',
            'schema' => 'Nie udało się przygotować bazy. Szczegóły są w storage/logs. Spróbuj ponownie.',
            'tables' => 'Nie udało się utworzyć tabel. Szczegóły są w storage/logs. Spróbuj ponownie.',
            'account' => 'Nie udało się utworzyć konta. Szczegóły są w storage/logs. Spróbuj ponownie.',
            'starter' => 'Nie udało się przygotować stron.',
            'extras' => 'Nie udało się dodać serwera i Steam. Możesz je ustawić później, w panelu administracyjnym.',
            'finish' => 'Nie udało się dokończyć instalacji. Szczegóły są w storage/logs.',
            'no_owner' => 'Konto właściciela nie ma uprawnień. Wróć do kroku „Ty i Twoja witryna” i utwórz je ponownie.',
            'db_locked' => 'Konto właściciela jest już w tej bazie danych, więc nie można teraz zmienić bazy.',
            'db_lost' => 'Baza danych nie odpowiada. Aby podłączyć inną, wpisz hasło konta właściciela.',
            'db_lost_old' => 'Baza danych nie odpowiada, a ta instalacja nie przechowuje danych właściciela, z którymi można porównać hasło. Popraw połączenie w config/database.php.',
        ],
    ],
    'done' => [
        'title' => 'Witryna „:name” jest zainstalowana',
        'ready' => 'Twoja strona jest gotowa',
        'lead_in' => 'Zalogowaliśmy Cię już jako właściciela.',
        'lead_out' => 'Zaloguj się na stronie, podając e-mail i hasło wpisane przed chwilą — panel administracyjny otworzy się po zalogowaniu.',
        'admin' => 'Otwórz panel administracyjny',
        'draft' => 'Strony i wygląd dla :game są zapisane jako szkic. Otwórz edytor, przejrzyj je i opublikuj.',
        'studio' => 'Otwórz edytor',
        'steam' => 'Połącz Steam',
        'mods_run' => 'Instalujemy moduły, :at z :count: :name',
        'mods_ok' => 'Zainstalowane moduły: :count.',
        'mods_unbound' => 'Moduły nie zostały zainstalowane: strona nie jest jeszcze połączona z Flute. Połącz ją w panelu administracyjnym, w sekcji „Rozszerzenia”.',
        'mods_bad' => 'Nie zainstalowano: :names. Zainstaluj je z panelu administracyjnego, tam zobaczysz przyczynę.',
        'site' => 'Otwórz witrynę',
        'next' => 'W panelu administracyjnym po lewej czeka „Pierwsze kroki”: logo, płatności, role.',
        'link_title' => 'Połącz serwer z witryną',
        'link_text' => 'Zainstaluj wtyczkę na serwerze gry i wykonaj polecenie w jego konsoli. Polecenie jest pokazywane tylko raz — skopiuj je teraz.',
        'link_download' => 'Pobierz wtyczkę',
    ],
    'panels' => [
        'last' => 'Przepisz nazwę, użytkownika i hasło do pól po lewej.',
        'back' => 'Wróć tutaj i kliknij „Sprawdź ponownie”.',
        'fast' => [
            'db' => 'W menu otwórz „Management”, a potem „Databases”.
Kliknij „New database”. Ustaw nazwę i hasło — login użytkownika panel uzupełni sam.',
            'ext' => 'W menu otwórz „Management”, a potem „PHP”.
Na karcie „PHP modules” wybierz wersję PHP swojej witryny, znajdź rozszerzenie i kliknij ikonę instalacji w jego wierszu.',
            'cron' => 'W menu otwórz „Management”, potem „Scheduler” i kliknij „New task”.
Przełącz na „Classic mode” i wklej całą linię w pole „Task”.',
            'speed' => 'Otwórz kartę strony, potem „Settings”, kartę „Backend (PHP, Reverse proxy, etc.)”, i wybierz handler PHP-FPM.
Na karcie „Static content” zaznacz „Enable Gzip”, ustaw poziom kompresji 5 i „Caching period (days)”, na przykład 30.
Na karcie „HTTPS” wybierz certyfikat w polu „SSL certificate (https)” — wtedy opcja „Enable HTTP2” stanie się dostępna.
Zainstaluj Redis w „Applications”, a potem przez SSH udostępnij go stronie przez socket, nie przez TCP bez hasła: wtedy instalator będzie tam trzymał cache strony.
OPcache jest już włączony w PHP panelu. Aby nie sprawdzał plików od nowa, w karcie strony otwórz „PHP settings”, znajdź opcache.validate_timestamps i ustaw 0.',
        ],
        'isp' => [
            'db' => 'Otwórz „Databases” i kliknij „Create a database”.
Ustaw nazwę, użytkownika i hasło. Panel może wygenerować hasło.',
            'ext' => 'Otwórz „PHP” i wybierz wersję PHP swojej witryny.
W sekcji „Extensions” kliknij „Install” lub „Enable” przy potrzebnym rozszerzeniu.',
            'cron' => 'Otwórz „CRON jobs” i utwórz zadanie.',
            'speed' => 'W ustawieniach strony wybierz tryb PHP „FastCGI (Nginx + PHP-FPM)”.
W tych samych ustawieniach włącz kompresję na poziomie 5 i cache dla plików statycznych.
W „PHP” wybierz wersję strony i włącz opcache w „Extensions”.
HTTP/2 włącza administrator w ustawieniach serwera WWW — dostaje go każda strona z certyfikatem SSL.',
        ],
        'hestia' => [
            'db' => 'Otwórz kartę „DB” i kliknij „Add Database”.
Ustaw nazwę, użytkownika i hasło.',
            'ext' => 'Połącz się z serwerem przez SSH.
Uruchom poniższe polecenie.',
            'cron' => 'Otwórz kartę „CRON” i kliknij „Add Cron Job”.',
            'speed' => 'Otwórz „Web”, edytuj stronę i włącz SSL z Let\'s Encrypt.
Ustawienia PHP trafiają do puli PHP-FPM strony lub do .user.ini: dodaj poniższe wiersze i zrestartuj PHP.
Zainstaluj Redis przez SSH (apt install redis-server) i udostępnij go stronie tylko przez socket, nie przez TCP bez hasła: wtedy instalator będzie tam trzymać cache strony.',
        ],
        'cpanel' => [
            'db' => 'W sekcji „Databases” otwórz „Database Wizard”.
Utwórz bazę i użytkownika. W kroku z uprawnieniami zaznacz „All privileges”.',
            'ext' => 'W sekcji „Software” otwórz „Select PHP Version” i zaznacz rozszerzenie.
Jeśli nie ma takiej pozycji, rozszerzenia włącza pomoc techniczna hostingu — napisz do niej.',
            'cron' => 'W sekcji „Advanced” otwórz „Cron Jobs” i kliknij „Add New Cron Job”.',
            'speed' => 'W sekcji „Software” otwórz „Optimize Website” i wybierz „Compress All Content”.
OPcache i HTTP/2 konfiguruje administrator serwera w WHM, „EasyApache 4”: rozszerzenie opcache i moduł mod_http2. Na hostingu współdzielonym napisz do supportu.
Redis w cPanel również instaluje administrator.',
        ],
        'plesk' => [
            'db' => 'W „Websites & Domains” otwórz „Databases” i kliknij „Add Database”.
W tym samym oknie utwórz użytkownika i hasło.',
            'ext' => 'Otwórz „Tools & Settings”, a potem „PHP Settings”.
Wybierz wersję PHP swojej witryny i zaznacz rozszerzenie na karcie „Extensions”. Tę sekcję widzi tylko administrator serwera.',
            'cron' => 'W „Websites & Domains” otwórz „Scheduled Tasks” i kliknij „Add Task”.
W polu „Run” wybierz „Cron style” i wpisz * * * * *.',
            'speed' => 'W „Websites & Domains” otwórz ustawienia „PHP” strony i włącz opcache.enable.
Wystaw dla strony certyfikat SSL: dzięki niemu Plesk sam serwuje strony przez HTTP/2 i kompresuje je brotli.
Administrator może dostroić PHP i nginx za jednym razem: „Tools & Settings”, „Performance Booster”.
Redis instaluje administrator serwera (przez SSH lub rozszerzeniem Docker); instalator używa go tylko przez socket zamknięty dla innych kont albo z hasłem.',
        ],
        'own' => [
            'name' => 'Własny serwer',
            'db' => 'Połącz się z serwerem przez SSH i otwórz konsolę MySQL.
Uruchom poniższe polecenia, podając własne hasło.',
            'ext' => 'Połącz się z serwerem przez SSH.
Uruchom poniższe polecenie.',
            'cron' => 'Uruchom crontab -e jako użytkownik witryny i dodaj linię.',
            'speed' => 'Wstaw poniższe wiersze PHP do pliku w folderze conf.d twojego PHP (na przykład 99-flute.ini) i zrestartuj PHP-FPM.
Zainstaluj Redis (apt install redis-server) i udostępnij go stronie tylko przez socket, nie przez TCP bez hasła: wtedy instalator będzie tam trzymać cache strony.
Włącz HTTPS i HTTP/2 w nginx lub Apache. Po instalacji panel administracyjny pokaże gotowe wiersze dla twojego serwera.',
        ],
    ],
];
