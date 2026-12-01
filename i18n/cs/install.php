<?php

return [
    'locked' => 'Web je už nainstalovaný, ale jeho nastavení bylo přepsáno. Obnovte složku config ze zálohy. Chcete-li ho nainstalovat znovu, smažte soubor storage/.installed.',
    'title' => 'Instalace Flute',
    'error_back' => 'Zpět k nastavení',
    'requirements' => [
        'installed' => 'nainstalováno',
        'not_installed' => 'není nainstalováno',
        'writable' => 'lze zapisovat',
        'not_writable' => 'nelze zapisovat',
    ],
    'common' => [
        'next' => 'Pokračovat',
        'back' => 'Zpět',
        'change' => 'Změnit',
        'copy' => 'Kopírovat',
        'language' => 'Jazyk instalace',
        'checking' => 'Kontrolujeme',
        'lost' => 'Server neodpověděl. Zkontrolujte připojení a zkuste to znovu.',
        'skip' => 'Přeskočit',
    ],
    'lang' => [
        'title' => 'Vyberte jazyk',
    ],
    'host' => [
        'title' => 'Kde web běží',
        'lead' => 'Ukážeme vám, kam kliknout přímo ve vašem panelu.',
        'detected' => 'Vypadá to na :panel. Pokud ne, vyberte ten svůj.',
        'own_hint' => 'bez panelu, přístup přes SSH',
        'unsure' => 'Nejste si jistí? Odkaz na panel najdete v e-mailu od hostingu.',
        'label' => 'Hosting',
    ],
    'check' => [
        'extensions' => 'Rozšíření: :passed z :total',
        'folders' => 'Složky pro soubory',
        'title' => 'Server potřebuje opravit',
        'lead' => 'Prošlo :passed z :total kontrol. Bez zbývajících se web nespustí.',
        'again' => 'Zkontrolovat znovu',
        'still' => 'Zatím není opraveno. Pokud jste nastavení právě změnili, počkejte minutu: hosting je použije se zpožděním.',
        'guide' => 'Jak zapnout rozšíření PHP',
        'advice_title' => 'Server je připravený a může být rychlejší',
        'advice_lead' => 'Nic z toho instalaci nebrání. Opravte, co zvládnete, dokud máte otevřený panel hostingu, nebo pokračujte.',
        'advice_more' => 'Vyplatí se opravit i tohle – instalaci to nebrání:',
        'advice_later' => 'Po instalaci administrace zkontroluje také kompresi a cache na živém webu a uchová tento seznam v „O systému“.',
        'speed_guide' => 'Kde web zrychlit',
        'ext' => [
            'title' => 'Rozšíření PHP „:name“ není zapnuté',
            'text' => 'Zapíná se v nastavení PHP na hostingu.',
        ],
        'php' => [
            'title' => 'Je potřeba PHP :name nebo novější',
            'text' => 'Web teď běží na PHP :current. Verze se mění v nastavení webu na hostingu.',
        ],
        'dir' => [
            'title' => 'Do složky „:name“ nelze zapisovat',
            'text' => 'Web do ní ukládá soubory. Nastavte jako vlastníka složky uživatele, pod kterým web běží.',
        ],
    ],
    'db' => [
        'title' => 'Připojte databázi',
        'lead' => 'Web v ní uchovává hráče, nákupy a nastavení. Databázi vytvoříte v panelu hostingu za minutu.',
        'kind' => 'Typ databáze',
        'name' => 'Název databáze',
        'user' => 'Uživatel databáze',
        'password' => 'Heslo k databázi',
        'password_ph' => 'Vložte heslo – ověříme ho sami',
        'owner_password' => 'Heslo účtu vlastníka',
        'host' => 'Databázový server',
        'port' => 'Port',
        'busy' => 'Ověřujeme připojení',
        'saved' => 'Databáze je už připojená. Heslo není potřeba zadávat znovu.',
        'guide' => 'Kde tyto údaje najdete',
        'guide_note' => 'Nemáte přístup k panelu? Stejné údaje posílá hosting e-mailem po vytvoření databáze.',
        'prefix_note' => 'Panel přidává „:prefix“ před název databáze i uživatele – zadejte je celé.',
        'ok' => [
            'empty' => 'Připojeno: :server, databáze je prázdná.',
            'used' => 'Připojeno: :server. V databázi už jsou tabulky (:count) – web přidá své vedle nich.',
            'missing' => 'Připojeno: :server. Databáze „:database“ zatím neexistuje – vytvoří se při instalaci.',
        ],
        'err' => [
            'name' => 'Název databáze může obsahovat jen písmena bez diakritiky, číslice a podtržítka.',
            'name_empty' => 'Zadejte název databáze.',
            'user_empty' => 'Zadejte uživatele databáze.',
            'host' => 'Adresa databázového serveru obsahuje nadbytečné znaky. Obvykle je to localhost.',
            'port' => 'Port je číslo: obvykle 3306 pro MySQL a 5432 pro PostgreSQL.',
            'driver' => 'Rozšíření PHP „:driver“ není na serveru zapnuté. Bez něj se web k tomuto typu databáze nepřipojí.',
            'denied' => 'Uživatel nebo heslo nesedí. Zkontrolujte je v panelu hostingu, v sekci databází.',
            'unreachable' => 'Databázový server neodpovídá. Zkontrolujte adresu a port: nejčastěji localhost a 3306.',
            'no_access' => 'Heslo je správné, ale uživatel nemá přístup k databázi „:database“. Udělte mu ho v panelu hostingu.',
            'cannot_create' => 'Databáze „:database“ neexistuje a tento uživatel ji nemůže vytvořit. Vytvořte ji v panelu hostingu a zkuste to znovu.',
            'old' => ':server :current je příliš starý. Je potřeba verze :required nebo novější.',
            'taken' => 'V této databázi už je nainstalovaný web Flute. Vyberte prázdnou databázi, nebo z ní odstraňte staré tabulky.',
            'unknown' => 'Nepodařilo se připojit k databázi. Zkontrolujte adresu serveru, název databáze, uživatele a heslo.',
        ],
    ],
    'you' => [
        'title' => 'Vy a váš web',
        'lead' => 'S tímto účtem se budete přihlašovat jako vlastník.',
        'email' => 'E-mail',
        'password' => 'Heslo',
        'password_ph' => 'Alespoň 8 znaků',
        'generate' => 'Vygenerovat',
        'site' => 'Název webu',
        'site_ph' => 'Například Arena Community',
        'login' => 'Přihlašovací jméno',
        'url' => 'Adresa webu',
        'timezone' => 'Časové pásmo',
        'language' => 'Jazyk webu',
        'key_ok' => 'Klíč je uložen. Web se připojí po dokončení instalace.',
        'key_bad' => 'Klíč nefungoval. Zkopírujte ho z účtu na flute-cms.com ještě jednou.',
        'preview' => 'Náčrt vašeho webu. Doplňuje se podle vašich odpovědí.',
        'owner' => 'vlastník',
        'err' => [
            'email' => 'Zkontrolujte e-mail: v adrese je chyba.',
            'login' => 'Přihlašovací jméno má 6 až 20 znaků: písmena bez diakritiky, číslice, tečky, pomlčky nebo podtržítka.',
            'password' => 'Heslo musí mít alespoň 8 znaků.',
            'name' => 'Zadejte název webu, nejvýše 100 znaků.',
            'url' => 'Adresa webu musí začínat http:// nebo https://.',
            'timezone' => 'Nepodařilo se zjistit časové pásmo.',
            'owner' => 'Účet vlastníka už existuje. Zadejte jeho heslo a pokračujte v instalaci.',
        ],
    ],
    'game' => [
        'title' => 'Co vaše komunita hraje',
        'lead' => 'Připravíme hotový vzhled a stránky pro tuto hru. Později je můžete změnit.',
        'database' => 'Databáze',
        'owner' => 'Vlastník',
        'install' => 'Nainstalovat',
        'welcome' => 'Komunita :game',
        'none' => 'Hotové sady nejsou k dispozici. Web se nainstaluje čistý; vzhled nastavíte v editoru Studio.',
    ],
    'key' => [
        'title' => 'Klíč Flute',
        'lead' => 'Klíč z vašeho účtu na flute-cms.com odemkne aktualizace systému a katalog modulů. Tento krok můžete přeskočit a klíč přidat později v administraci.',
        'label' => 'Klíč',
        'mods_title' => 'Co nainstalovat spolu s webem',
        'mods_wait' => 'Zadejte klíč – ukážeme moduly, které můžete nainstalovat hned.',
        'mods_lead' => 'Zaškrtnuté moduly se nainstalují hned po webu.',
        'mods_none' => 'Katalog modulů teď není dostupný. Moduly můžete nainstalovat později v administraci.',
        'mods_later' => 'Klíč je připojen. Moduly nainstalujete v administraci, v sekci „Rozšíření“.',
        'mods_recommended' => 'Doporučeno pro vaši hru',
    ],
    'server' => [
        'title' => 'Přidejte herní server',
        'lead' => 'Web bude ukazovat jeho stav, mapu a hráče. Tento krok můžete přeskočit a server přidat později.',
        'address' => 'Adresa serveru',
        'map' => 'Mapa',
        'players' => 'Hráči',
        'card_wait' => 'Tady se objeví váš server',
        'online' => 'Server odpovídá: :name.',
        'offline' => 'Server neodpověděl. Přidáme ho i tak – adresu a port můžete opravit v administraci.',
        'bad' => 'Adresa vypadá jako 1.2.3.4:27015 nebo play.example.com.',
    ],
    'steam' => [
        'title' => 'Přihlášení přes Steam',
        'lead' => 'Hráči se budou moci přihlašovat přes Steam a vy si hned po instalaci propojíte vlastní účet. Je k tomu potřeba klíč Steam Web API, který je zdarma. Tento krok můžete přeskočit.',
        'label' => 'Klíč Steam Web API',
        'get' => 'Získat klíč na webu Steam',
        'domain' => 'Do pole „Domain Name“ zadejte :host.',
        'ok' => 'Klíč má správný formát. Steam ho ověří při prvním přihlášení.',
        'bad' => 'Klíč Steam má 32 znaků: číslice a písmena A až F.',
    ],
    'cron' => [
        'title' => 'Zapněte úlohy na pozadí',
        'lead' => 'Bez nich se neodesílají e-maily ani oznámení, neinstalují se aktualizace a neproběhne nic odloženého: nákupy nevyprší, exporty dat se nespustí. Přidejte do plánovače na hostingu úlohu, která se spouští každou minutu.',
        'guide' => 'Kam úlohu přidat',
        'waiting' => 'Čekáme na první spuštění. Obvykle to trvá do minuty.',
        'ok' => 'Úlohy na pozadí běží.',
        'later' => 'Můžete pokračovat a zapnout je později – administrace vám to připomene.',
        'skip' => 'Udělám to později',
        'added' => 'Instalátor už úlohu do plánovače v panelu přidal, nemusíte nic dělat. Spouští se jednou za minutu.',
    ],
    'connect' => [
        'via' => 'Přes :panel',
        'manual' => 'Udělám to ručně',
        'lead' => 'Instalátor sám vytvoří databázi a přidá úlohy na pozadí. Potřebuje k tomu přihlášení do vašeho panelu.',
        'address' => 'Adresa panelu',
        'site' => 'Web',
        'pick' => 'V panelu je několik webů. Vyberte ten, který instalujete, a klikněte znovu.',
        'no_sites' => 'Panel pro toto přihlášení neukázal žádný web.',
        'login' => 'Přihlašovací jméno do panelu',
        'secret' => 'Heslo do panelu',
        'hint_hestia' => 'Je potřeba správce panelu. Místo hesla lze použít přístupový klíč.',
        'hint_plesk' => 'Databázi vytvoří kterýkoli uživatel Plesk; úlohu a rozšíření přidá jen správce serveru. Místo hesla lze použít klíč API.',
        'guide' => 'Co instalátor udělá',
        'steps' => 'Vytvoří databázi a jejího uživatele se silným heslem.
Přidá do plánovače úlohu, která se spouští každou minutu.
Údaje o databázi sem vyplní sám – nemusíte nic přepisovat.',
        'note' => 'Přihlášení se použije jednou a nikam se neukládá.',
        'go' => 'Vytvořit databázi',
        'busy' => 'Vytváříme databázi v panelu…',
        'made' => 'Databáze „:name“ byla vytvořena přes :panel.',
        'made_cron' => 'Úlohy na pozadí jsou také přidané.',
        'ext_via' => 'Zapnout přes :panel',
        'ext_go' => 'Zapnout rozšíření',
        'ext_busy' => 'Panel instaluje rozšíření. Obvykle to trvá méně než minutu; stránka se obnoví sama.',
        'ext_left' => 'Tato rozšíření v panelu nejsou: :names. Zapněte je podle návodu vpravo.',
        'err' => [
            'auth' => 'Panel nepřijal přihlašovací jméno nebo heslo.',
            'address' => 'Instalátor se připojuje jen k panelu na tomto serveru. Zadejte 127.0.0.1 s portem panelu, například 127.0.0.1:8888.',
            'unreachable' => 'Panel na tomto serveru neodpovídá. Udělejte tento krok sami – návod je vpravo.',
            'rights' => 'Panel to tomuto uživateli nedovolí. Přihlaste se jako správce serveru, nebo krok udělejte sami.',
            'limit' => 'Váš tarif v panelu už nemá volné databáze nebo naplánované úlohy.',
            'exists' => 'Databáze s tímto názvem už existuje. Vytvořte ji sami pod jiným názvem.',
            'twofa' => 'Panel při přihlášení vyžaduje kód a tak se instalátor přihlásit neumí. Udělejte tento krok sami.',
            'hestia_blocked' => 'HestiaCP nepřijímá požadavky ze samotného serveru. Spusťte na něm jako root: v-add-sys-api-ip 127.0.0.1 – a klikněte znovu.',
            'hestia_off' => 'V HestiaCP je vypnuté API. Zapněte ho: „Server settings“, „System“, „API“.',
            'unknown' => 'Panel odpověděl chybou. Udělejte tento krok sami – návod je vpravo.',
        ],
    ],
    'run' => [
        'title' => 'Instalujeme',
        'lead' => 'Obvykle to trvá méně než minutu. Pokud se instalace přeruší, otevřete tuto stránku znovu – budeme pokračovat od stejného místa.',
        'database' => 'Připojujeme databázi',
        'schema' => 'Připravujeme databázi',
        'tables' => 'Vytváříme tabulky a role',
        'account' => 'Vytváříme váš účet a web',
        'starter' => 'Připravujeme stránky a vzhled',
        'extras' => 'Přidáváme server a přihlášení přes Steam',
        'finish' => 'Ověřujeme, že vše funguje',
        'failed' => 'Instalace se zastavila',
        'retry' => 'Zkusit znovu',
        'fix' => 'Opravit odpovědi',
        'building' => 'Sestavujeme web.',
        'slow' => 'Stále probíhá, uplynulo :time.',
        'err' => [
            'unknown' => 'Taková fáze instalace neexistuje.',
            'order' => 'Nejdřív musí proběhnout předchozí fáze. Načtěte stránku znovu.',
            'database' => 'Nepodařilo se uložit připojení k databázi. Zkontrolujte, že lze zapisovat do složky config.',
            'schema' => 'Nepodařilo se připravit databázi. Podrobnosti jsou ve storage/logs. Zkuste to znovu.',
            'tables' => 'Nepodařilo se vytvořit tabulky. Podrobnosti jsou ve storage/logs. Zkuste to znovu.',
            'account' => 'Nepodařilo se vytvořit účet. Podrobnosti jsou ve storage/logs. Zkuste to znovu.',
            'starter' => 'Nepodařilo se připravit stránky.',
            'extras' => 'Nepodařilo se přidat server a Steam. Můžete je nastavit později v administraci.',
            'finish' => 'Nepodařilo se dokončit instalaci. Podrobnosti jsou ve storage/logs.',
            'no_owner' => 'Účet vlastníka nemá oprávnění. Vraťte se na krok „Vy a váš web“ a vytvořte ho znovu.',
            'db_locked' => 'Účet vlastníka už je v této databázi, takže databázi teď nelze změnit.',
            'db_lost' => 'Databáze neodpovídá. Chcete-li připojit jinou, zadejte heslo účtu vlastníka.',
            'db_lost_old' => 'Databáze neodpovídá a tato instalace nemá záznam vlastníka, podle kterého by šlo heslo ověřit. Opravte připojení v config/database.php.',
        ],
    ],
    'done' => [
        'title' => 'Web „:name“ je nainstalovaný',
        'ready' => 'Váš web je připraven',
        'lead_in' => 'Už jste přihlášeni jako vlastník.',
        'lead_out' => 'Přihlaste se na webu e-mailem a heslem, které jste právě zadali — administrace se otevře po přihlášení.',
        'admin' => 'Otevřít administraci',
        'draft' => 'Stránky a vzhled pro :game jsou uložené jako koncept. Otevřete editor, projděte si je a zveřejněte.',
        'studio' => 'Otevřít editor',
        'steam' => 'Propojit Steam',
        'mods_run' => 'Instalujeme moduly, :at z :count: :name',
        'mods_ok' => 'Nainstalované moduly: :count.',
        'mods_unbound' => 'Moduly se nenainstalovaly: web ještě není připojený k Flute. Připojte ho v administraci v části „Rozšíření“.',
        'mods_bad' => 'Nenainstalovalo se: :names. Nainstalujte je z administrace, uvidíte tam důvod.',
        'site' => 'Otevřít web',
        'next' => 'V administraci vlevo na vás čeká „Začínáme“: logo, platby, role.',
        'link_title' => 'Propojte server s webem',
        'link_text' => 'Nainstalujte plugin na herní server a spusťte příkaz v jeho konzoli. Příkaz se zobrazí jen jednou – zkopírujte si ho hned.',
        'link_download' => 'Stáhnout plugin',
    ],
    'panels' => [
        'last' => 'Přepište název, uživatele a heslo do polí vlevo.',
        'back' => 'Vraťte se sem a klikněte na „Zkontrolovat znovu“.',
        'fast' => [
            'db' => 'V nabídce otevřete „Management“ a potom „Databases“.
Klikněte na „New database“. Nastavte název a heslo – přihlašovací jméno uživatele doplní panel sám.',
            'ext' => 'V nabídce otevřete „Management“ a potom „PHP“.
Na kartě „PHP modules“ vyberte verzi PHP svého webu, najděte rozšíření a klikněte na ikonu instalace v jeho řádku.',
            'cron' => 'V nabídce otevřete „Management“, potom „Scheduler“ a klikněte na „New task“.
Přepněte na „Classic mode“ a vložte celý řádek do pole „Task“.',
            'speed' => 'Otevřete kartu webu, potom „Settings“, kartu „Backend (PHP, Reverse proxy, etc.)“, a vyberte obslužnou rutinu PHP-FPM.
Na kartě „Static content“ zaškrtněte „Enable Gzip“, nastavte úroveň komprese 5 a „Caching period (days)“, například 30.
Na kartě „HTTPS“ vyberte certifikát v poli „SSL certificate (https)“ – potom bude dostupná volba „Enable HTTP2“.
Nainstalujte Redis v „Applications“, potom přes SSH ho zpřístupněte webu přes socket, ne přes TCP bez hesla: pak v něm instalátor bude držet cache webu.
OPcache je v PHP panelu už zapnutý. Aby znovu nekontroloval soubory, otevřete v kartě webu „PHP settings“, najděte opcache.validate_timestamps a nastavte 0.',
        ],
        'isp' => [
            'db' => 'Otevřete „Databases“ a klikněte na „Create a database“.
Nastavte název, uživatele a heslo. Heslo umí panel vygenerovat sám.',
            'ext' => 'Otevřete „PHP“ a vyberte verzi PHP svého webu.
V části „Extensions“ klikněte u potřebného rozšíření na „Install“ nebo „Enable“.',
            'cron' => 'Otevřete „CRON jobs“ a vytvořte úlohu.',
            'speed' => 'V nastavení webu zvolte režim PHP „FastCGI (Nginx + PHP-FPM)“.
Ve stejném nastavení zapněte kompresi na úrovni 5 a cache pro statické soubory.
V „PHP“ zvolte verzi webu a zapněte opcache v „Extensions“.
HTTP/2 zapíná administrátor v nastavení webového serveru – dostane ho každý web s certifikátem SSL.',
        ],
        'hestia' => [
            'db' => 'Otevřete kartu „DB“ a klikněte na „Add Database“.
Nastavte název, uživatele a heslo.',
            'ext' => 'Připojte se k serveru přes SSH.
Spusťte příkaz níže.',
            'cron' => 'Otevřete kartu „CRON“ a klikněte na „Add Cron Job“.',
            'speed' => 'Otevřete „Web“, upravte web a zapněte SSL s Let\'s Encrypt.
Nastavení PHP patří do poolu PHP-FPM webu nebo do .user.ini: přidejte řádky níže a restartujte PHP.
Nainstalujte Redis přes SSH (apt install redis-server) a zpřístupněte ho webu jen přes socket, ne přes TCP bez hesla: pak v něm instalátor bude držet cache webu.',
        ],
        'cpanel' => [
            'db' => 'V části „Databases“ otevřete „Database Wizard“.
Vytvořte databázi a uživatele. V kroku s oprávněními zaškrtněte „All privileges“.',
            'ext' => 'V části „Software“ otevřete „Select PHP Version“ a zaškrtněte rozšíření.
Pokud tam tato položka není, rozšíření zapíná podpora hostingu – napište jí.',
            'cron' => 'V části „Advanced“ otevřete „Cron Jobs“ a klikněte na „Add New Cron Job“.',
            'speed' => 'V části „Software“ otevřete „Optimize Website“ a zvolte „Compress All Content“.
OPcache a HTTP/2 nastavuje administrátor serveru ve WHM, „EasyApache 4“: rozšíření opcache a modul mod_http2. Na sdíleném hostingu napište podpoře.
Redis v cPanelu instaluje také administrátor.',
        ],
        'plesk' => [
            'db' => 'V „Websites & Domains“ otevřete „Databases“ a klikněte na „Add Database“.
Ve stejném okně vytvořte uživatele a heslo.',
            'ext' => 'Otevřete „Tools & Settings“ a potom „PHP Settings“.
Vyberte verzi PHP svého webu a na kartě „Extensions“ zaškrtněte rozšíření. Tuto část vidí jen správce serveru.',
            'cron' => 'V „Websites & Domains“ otevřete „Scheduled Tasks“ a klikněte na „Add Task“.
V poli „Run“ vyberte „Cron style“ a zadejte * * * * *.',
            'speed' => 'Ve „Websites & Domains“ otevřete nastavení „PHP“ webu a zapněte opcache.enable.
Vystavte pro web certifikát SSL: s ním Plesk sám servíruje stránky přes HTTP/2 a komprimuje je pomocí brotli.
Administrátor může vyladit PHP i nginx najednou: „Tools & Settings“, „Performance Booster“.
Redis instaluje administrátor serveru (přes SSH nebo rozšířením Docker); instalátor ho použije jen přes socket uzavřený ostatním účtům nebo s heslem.',
        ],
        'own' => [
            'name' => 'Vlastní server',
            'db' => 'Připojte se k serveru přes SSH a otevřete konzoli MySQL.
Spusťte příkazy níže s vlastním heslem.',
            'ext' => 'Připojte se k serveru přes SSH.
Spusťte příkaz níže.',
            'cron' => 'Spusťte crontab -e jako uživatel webu a přidejte řádek.',
            'speed' => 'Vložte řádky PHP níže do souboru ve složce conf.d vašeho PHP (například 99-flute.ini) a restartujte PHP-FPM.
Nainstalujte Redis (apt install redis-server) a zpřístupněte ho webu jen přes socket, ne přes TCP bez hesla: pak v něm instalátor bude držet cache webu.
Zapněte HTTPS a HTTP/2 v nginx nebo Apache. Po instalaci administrace ukáže hotové řádky pro váš server.',
        ],
    ],
];
