<?php

return [
    'locked' => 'Webbplatsen är redan installerad, men inställningarna har skrivits över. Återställ mappen config från en säkerhetskopia. Ta bort filen storage/.installed om du vill installera på nytt.',
    'title' => 'Installera Flute',
    'error_back' => 'Tillbaka till installationen',
    'requirements' => [
        'installed' => 'installerat',
        'not_installed' => 'inte installerat',
        'writable' => 'skrivbar',
        'not_writable' => 'inte skrivbar',
    ],
    'common' => [
        'next' => 'Fortsätt',
        'back' => 'Tillbaka',
        'change' => 'Ändra',
        'copy' => 'Kopiera',
        'language' => 'Installationsspråk',
        'checking' => 'Kontrollerar',
        'lost' => 'Servern svarade inte. Kontrollera din anslutning och försök igen.',
        'skip' => 'Hoppa över',
    ],
    'lang' => [
        'title' => 'Välj språk',
    ],
    'host' => [
        'title' => 'Var ligger webbplatsen',
        'lead' => 'Vi visar var du ska klicka i just din panel.',
        'detected' => 'Det här ser ut som :panel. Om det inte stämmer väljer du din egen.',
        'own_hint' => 'ingen panel, åtkomst via SSH',
        'unsure' => 'Osäker? Länken till din panel finns i mejlet från ditt webbhotell.',
        'label' => 'Webbhotell',
    ],
    'check' => [
        'extensions' => 'Tillägg: :passed av :total',
        'folders' => 'Mappar för filer',
        'title' => 'Servern behöver åtgärdas',
        'lead' => ':passed av :total kontroller godkända. Webbplatsen startar inte utan resten.',
        'again' => 'Kontrollera igen',
        'still' => 'Inte åtgärdat än. Om du just har ändrat inställningarna, vänta en minut: webbhotellet tillämpar dem med viss fördröjning.',
        'guide' => 'Så aktiverar du ett PHP-tillägg',
        'advice_title' => 'Servern är redo, och den kan bli snabbare',
        'advice_lead' => 'Inget av detta stoppar installationen. Åtgärda det du kan medan webbhotellets panel är öppen, eller fortsätt.',
        'advice_more' => 'Också värt att åtgärda – detta stoppar inte installationen:',
        'advice_later' => 'Efter installationen kontrollerar administrationen även komprimering och cachning på den publicerade webbplatsen och sparar den här listan under ”Om systemet”.',
        'speed_guide' => 'Var webbplatsen kan snabbas upp',
        'ext' => [
            'title' => 'PHP-tillägget ”:name” är inte aktiverat',
            'text' => 'Det slås på i PHP-inställningarna hos ditt webbhotell.',
        ],
        'php' => [
            'title' => 'PHP :name eller nyare krävs',
            'text' => 'Webbplatsen körs på PHP :current. Versionen ändras i webbplatsens inställningar hos ditt webbhotell.',
        ],
        'dir' => [
            'title' => 'Mappen ”:name” är inte skrivbar',
            'text' => 'Webbplatsen sparar filer där. Gör användaren som webbplatsen körs som till ägare av mappen.',
        ],
    ],
    'db' => [
        'title' => 'Anslut en databas',
        'lead' => 'Där sparar webbplatsen spelare, köp och inställningar. Det tar en minut att skapa en databas i webbhotellets panel.',
        'kind' => 'Databastyp',
        'name' => 'Databasens namn',
        'user' => 'Databasanvändare',
        'password' => 'Databasens lösenord',
        'password_ph' => 'Klistra in lösenordet – vi kontrollerar det själva',
        'owner_password' => 'Lösenord för ägarkontot',
        'host' => 'Databasserver',
        'port' => 'Port',
        'busy' => 'Kontrollerar anslutningen',
        'saved' => 'Databasen är redan ansluten. Du behöver inte ange lösenordet igen.',
        'guide' => 'Var du hittar de här uppgifterna',
        'guide_note' => 'Kommer du inte åt panelen? Webbhotellet skickar samma uppgifter via mejl när databasen har skapats.',
        'prefix_note' => 'Panelen lägger till ”:prefix” framför databasens och användarens namn – ange dem i sin helhet.',
        'ok' => [
            'empty' => 'Ansluten: :server, databasen är tom.',
            'used' => 'Ansluten: :server. Databasen har redan tabeller (:count) – webbplatsen lägger till sina egna bredvid dem.',
            'missing' => 'Ansluten: :server. Databasen ”:database” finns inte än – installationen skapar den.',
        ],
        'err' => [
            'name' => 'Ett databasnamn får bara innehålla latinska bokstäver, siffror och understreck.',
            'name_empty' => 'Ange databasens namn.',
            'user_empty' => 'Ange databasanvändaren.',
            'host' => 'Databasserverns adress innehåller överflödiga tecken. Oftast är den localhost.',
            'port' => 'Porten är ett tal: oftast 3306 för MySQL och 5432 för PostgreSQL.',
            'driver' => 'PHP-tillägget ”:driver” är inte aktiverat på servern. Utan det kan webbplatsen inte nå den här typen av databas.',
            'denied' => 'Användaren eller lösenordet fungerade inte. Kontrollera dem i webbhotellets panel, under databaser.',
            'unreachable' => 'Databasservern svarar inte. Kontrollera adressen och porten: oftast localhost och 3306.',
            'no_access' => 'Lösenordet stämmer, men användaren har inte åtkomst till databasen ”:database”. Ge åtkomst i webbhotellets panel.',
            'cannot_create' => 'Databasen ”:database” finns inte, och den här användaren kan inte skapa den. Skapa den i webbhotellets panel och försök igen.',
            'old' => ':server :current är för gammal. Version :required eller nyare krävs.',
            'taken' => 'En Flute-webbplats är redan installerad i den här databasen. Välj en tom databas eller ta bort de gamla tabellerna ur den.',
            'unknown' => 'Det gick inte att ansluta till databasen. Kontrollera serveradressen, databasens namn, användaren och lösenordet.',
        ],
    ],
    'you' => [
        'title' => 'Du och din webbplats',
        'lead' => 'Med det här kontot loggar du in som ägare.',
        'email' => 'E-post',
        'password' => 'Lösenord',
        'password_ph' => 'Minst 8 tecken',
        'generate' => 'Skapa',
        'site' => 'Webbplatsens namn',
        'site_ph' => 'Till exempel Arena Community',
        'login' => 'Användarnamn',
        'url' => 'Webbplatsens adress',
        'timezone' => 'Tidszon',
        'language' => 'Webbplatsens språk',
        'key_ok' => 'Nyckeln är sparad. Webbplatsen ansluts när installationen är klar.',
        'key_bad' => 'Nyckeln fungerade inte. Kopiera den från ditt konto på flute-cms.com en gång till.',
        'preview' => 'En skiss av din webbplats. Den fylls i medan du svarar.',
        'owner' => 'ägare',
        'err' => [
            'email' => 'Kontrollera e-postadressen: den innehåller ett fel.',
            'login' => 'Ett användarnamn består av 6 till 20 latinska bokstäver, siffror, punkter, bindestreck eller understreck.',
            'password' => 'Lösenordet måste vara minst 8 tecken långt.',
            'name' => 'Ange webbplatsens namn, högst 100 tecken.',
            'url' => 'Webbplatsens adress måste börja med http:// eller https://.',
            'timezone' => 'Det gick inte att avgöra tidszonen.',
            'owner' => 'Ägarkontot finns redan. Ange dess lösenord för att fortsätta installationen.',
        ],
    ],
    'game' => [
        'title' => 'Vad spelar din community',
        'lead' => 'Vi ordnar ett färdigt utseende och färdiga sidor för det här spelet. Du kan ändra dem senare.',
        'database' => 'Databas',
        'owner' => 'Ägare',
        'install' => 'Installera',
        'welcome' => 'Community för :game',
        'none' => 'Det finns inga färdiga paket. Webbplatsen installeras tom, och utseendet ställer du in i Studio.',
    ],
    'key' => [
        'title' => 'Flute-nyckel',
        'lead' => 'Nyckeln från ditt konto på flute-cms.com låser upp uppdateringar av motorn och modulkatalogen. Du kan hoppa över det här steget och lägga till nyckeln senare i adminpanelen.',
        'label' => 'Nyckel',
        'mods_title' => 'Vad som ska installeras med webbplatsen',
        'mods_wait' => 'Ange nyckeln – så visar vi modulerna du kan installera direkt.',
        'mods_lead' => 'De markerade modulerna installeras direkt efter webbplatsen.',
        'mods_none' => 'Modulkatalogen är inte tillgänglig just nu. Du kan installera moduler senare i adminpanelen.',
        'mods_later' => 'Nyckeln är ansluten. Installera moduler i adminpanelen under ”Tillägg”.',
        'mods_recommended' => 'Rekommenderas för ditt spel',
    ],
    'server' => [
        'title' => 'Lägg till en spelserver',
        'lead' => 'Webbplatsen visar serverns status, karta och spelare. Du kan hoppa över det här steget och lägga till en server senare.',
        'address' => 'Serveradress',
        'map' => 'Karta',
        'players' => 'Spelare',
        'card_wait' => 'Din server visas här',
        'online' => 'Servern svarar: :name.',
        'offline' => 'Servern svarade inte. Vi lägger till den ändå – du kan rätta adressen och porten i adminpanelen.',
        'bad' => 'En adress ser ut som 1.2.3.4:27015 eller play.example.com.',
    ],
    'steam' => [
        'title' => 'Logga in med Steam',
        'lead' => 'Spelare kan logga in via Steam, och du kopplar ditt eget konto direkt efter installationen. Det kräver en Steam Web API-nyckel, som är gratis. Du kan hoppa över det här steget.',
        'label' => 'Steam Web API-nyckel',
        'get' => 'Hämta en nyckel på Steams webbplats',
        'domain' => 'Ange :host i fältet ”Domain Name”.',
        'ok' => 'Nyckeln har rätt format. Steam kontrollerar den vid första inloggningen.',
        'bad' => 'En Steam-nyckel är 32 tecken: siffror och bokstäverna A till F.',
    ],
    'cron' => [
        'title' => 'Slå på bakgrundsjobb',
        'lead' => 'Utan dem skickas inga mejl eller aviseringar, uppdateringar installeras inte och inget som ska ske senare blir gjort: köp löper inte ut, dataexporter körs inte. Lägg till ett jobb i webbhotellets schemaläggare som körs varje minut.',
        'guide' => 'Var du lägger till jobbet',
        'waiting' => 'Väntar på första körningen. Det tar oftast upp till en minut.',
        'ok' => 'Bakgrundsjobben är igång.',
        'later' => 'Du kan fortsätta och slå på dem senare – adminpanelen påminner dig.',
        'skip' => 'Jag gör det senare',
        'added' => 'Installationsprogrammet har redan lagt till jobbet i panelens schemaläggare, du behöver inte göra något. Det körs en gång i minuten.',
    ],
    'connect' => [
        'via' => 'Via :panel',
        'manual' => 'Jag gör det själv',
        'lead' => 'Installationsprogrammet skapar databasen och lägger till bakgrundsjobben åt dig. Då behövs din inloggning till panelen.',
        'address' => 'Panelens adress',
        'site' => 'Webbplats',
        'pick' => 'Panelen har flera webbplatser. Välj den du installerar och klicka igen.',
        'no_sites' => 'Panelen visade inga webbplatser för den här inloggningen.',
        'login' => 'Användarnamn i panelen',
        'secret' => 'Lösenord till panelen',
        'hint_hestia' => 'Panelens administratör krävs. En åtkomstnyckel fungerar i stället för lösenordet.',
        'hint_plesk' => 'Vilken Plesk-användare som helst kan skapa databasen; bara serverns administratör lägger till jobbet och tilläggen. En API-nyckel fungerar i stället för lösenordet.',
        'guide' => 'Vad installationsprogrammet gör',
        'steps' => 'Skapar en databas och dess användare med ett starkt lösenord.
Lägger till ett jobb i schemaläggaren som körs varje minut.
Fyller själv i databasuppgifterna här – du behöver inte kopiera något.',
        'note' => 'Inloggningen används en gång och sparas inte någonstans.',
        'go' => 'Skapa databasen',
        'busy' => 'Skapar databasen i panelen…',
        'made' => 'Databasen ”:name” skapades via :panel.',
        'made_cron' => 'Bakgrundsjobben har också lagts till.',
        'ext_via' => 'Aktivera via :panel',
        'ext_go' => 'Aktivera tillägg',
        'ext_busy' => 'Panelen installerar tilläggen. Det tar oftast under en minut, och sidan uppdateras av sig själv.',
        'ext_left' => 'Panelen har inte de här tilläggen: :names. Aktivera dem med hjälp av guiden till höger.',
        'err' => [
            'auth' => 'Panelen godtog inte användarnamnet eller lösenordet.',
            'address' => 'Installationsprogrammet ansluter bara till en panel på samma server. Ange 127.0.0.1 med panelens port, till exempel 127.0.0.1:8888.',
            'unreachable' => 'Panelen svarar inte på den här servern. Gör det här steget själv – guiden finns till höger.',
            'rights' => 'Panelen tillåter inte den här användaren att göra det. Logga in som serverns administratör eller gör steget själv.',
            'limit' => 'Ditt abonnemang i panelen har inga databaser eller schemalagda jobb kvar.',
            'exists' => 'Det finns redan en databas med det här namnet. Skapa en själv med ett annat namn.',
            'twofa' => 'Panelen kräver en inloggningskod, och så kan installationsprogrammet inte logga in. Gör steget själv.',
            'hestia_blocked' => 'HestiaCP tar inte emot förfrågningar från själva servern. Kör på den som root: v-add-sys-api-ip 127.0.0.1 – och klicka igen.',
            'hestia_off' => 'API-åtkomsten är avstängd i HestiaCP. Slå på den: ”Server settings”, ”System”, ”API”.',
            'unknown' => 'Panelen svarade med ett fel. Gör steget själv – guiden finns till höger.',
        ],
    ],
    'run' => [
        'title' => 'Installerar',
        'lead' => 'Oftast under en minut. Om något avbryter öppnar du den här sidan igen – vi fortsätter där vi var.',
        'database' => 'Ansluter databasen',
        'schema' => 'Förbereder databasen',
        'tables' => 'Skapar tabeller och roller',
        'account' => 'Skapar ditt konto och din webbplats',
        'starter' => 'Förbereder sidor och utseende',
        'extras' => 'Lägger till servern och Steam-inloggningen',
        'finish' => 'Kontrollerar att allt fungerar',
        'failed' => 'Installationen har stannat',
        'retry' => 'Försök igen',
        'fix' => 'Rätta svaren',
        'building' => 'Bygger webbplatsen.',
        'slow' => 'Pågår fortfarande, :time hittills.',
        'err' => [
            'unknown' => 'Det finns inget sådant installationssteg.',
            'order' => 'Det föregående steget måste köras först. Ladda om sidan.',
            'database' => 'Det gick inte att spara databasanslutningen. Kontrollera att mappen config är skrivbar.',
            'schema' => 'Det gick inte att förbereda databasen. Detaljer finns i storage/logs. Försök igen.',
            'tables' => 'Det gick inte att skapa tabellerna. Detaljer finns i storage/logs. Försök igen.',
            'account' => 'Det gick inte att skapa kontot. Detaljer finns i storage/logs. Försök igen.',
            'starter' => 'Det gick inte att förbereda sidorna.',
            'extras' => 'Det gick inte att lägga till servern och Steam. Du kan ställa in dem senare i adminpanelen.',
            'finish' => 'Det gick inte att slutföra installationen. Detaljer finns i storage/logs.',
            'no_owner' => 'Ägarkontot saknar behörigheter. Gå tillbaka till ”Du och din webbplats” och skapa det igen.',
            'db_locked' => 'Ägarkontot finns redan i den här databasen, så databasen kan inte bytas nu.',
            'db_lost' => 'Databasen svarar inte. Ange ägarkontots lösenord för att ansluta en annan.',
            'db_lost_old' => 'Databasen svarar inte, och den här installationen har ingen ägarpost att kontrollera ett lösenord mot. Rätta anslutningen i config/database.php.',
        ],
    ],
    'done' => [
        'title' => '”:name” är installerad',
        'ready' => 'Din webbplats är klar',
        'lead_in' => 'Du är redan inloggad som ägare.',
        'lead_out' => 'Logga in på webbplatsen med e-postadressen och lösenordet du just angav – adminpanelen öppnas när du är inloggad.',
        'admin' => 'Öppna adminpanelen',
        'draft' => 'Sidorna och utseendet för :game är sparade som utkast. Öppna redigeraren, gå igenom dem och publicera.',
        'studio' => 'Öppna redigeraren',
        'steam' => 'Koppla Steam',
        'mods_run' => 'Installerar moduler, :at av :count: :name',
        'mods_ok' => 'Installerade moduler: :count.',
        'mods_unbound' => 'Modulerna installerades inte: webbplatsen är inte ansluten till Flute än. Anslut den i adminpanelen under ”Tillägg”.',
        'mods_bad' => 'Inte installerade: :names. Installera dem från adminpanelen, där visas orsaken.',
        'site' => 'Öppna webbplatsen',
        'next' => '”Kom igång” väntar i adminpanelens sidomeny: logotyp, betalningar, roller.',
        'link_title' => 'Koppla servern till webbplatsen',
        'link_text' => 'Installera pluginet på spelservern och kör kommandot i dess konsol. Kommandot visas bara en gång – kopiera det nu.',
        'link_download' => 'Ladda ner pluginet',
    ],
    'panels' => [
        'last' => 'Kopiera namnet, användaren och lösenordet till fälten till vänster.',
        'back' => 'Kom tillbaka hit och klicka på ”Kontrollera igen”.',
        'fast' => [
            'db' => 'Öppna ”Management” i menyn och sedan ”Databases”.
Klicka på ”New database”. Ange ett namn och ett lösenord – panelen fyller själv i användarens inloggningsnamn.',
            'ext' => 'Öppna ”Management” i menyn och sedan ”PHP”.
Välj webbplatsens PHP-version på fliken ”PHP modules”, leta upp tillägget och klicka på installationsikonen på dess rad.',
            'cron' => 'Öppna ”Management” i menyn, sedan ”Scheduler”, och klicka på ”New task”.
Byt till ”Classic mode” och klistra in hela raden i fältet ”Task”.',
            'speed' => 'Öppna webbplatsens kort, sedan ”Settings”, fliken ”Backend (PHP, Reverse proxy, etc.)”, och välj hanteraren PHP-FPM.
Kryssa i ”Enable Gzip” på fliken ”Static content”, sätt komprimeringsnivån till 5 och ange en ”Caching period (days)”, till exempel 30.
Välj ett certifikat i ”SSL certificate (https)” på fliken ”HTTPS” — därefter blir ”Enable HTTP2” tillgängligt.
Installera Redis under ”Applications” och öppna det sedan via SSH för webbplatsen genom en socket, inte via TCP utan lösenord: då lägger installationsprogrammet webbplatsens cache där.
OPcache är redan på i panelens PHP. För att den inte ska kontrollera filerna om och om igen, öppna ”PHP settings” i webbplatsens kort, leta upp opcache.validate_timestamps och sätt 0.',
        ],
        'isp' => [
            'db' => 'Öppna ”Databases” och klicka på ”Create a database”.
Ange ett namn, en användare och ett lösenord. Panelen kan skapa lösenordet åt dig.',
            'ext' => 'Öppna ”PHP” och välj webbplatsens PHP-version.
Klicka på ”Install” eller ”Enable” under ”Extensions”, bredvid det tillägg du behöver.',
            'cron' => 'Öppna ”CRON jobs” och skapa ett jobb.',
            'speed' => 'Välj PHP-läget ”FastCGI (Nginx + PHP-FPM)” i webbplatsens inställningar.
Slå på komprimering på nivå 5 och cachning av statiska filer i samma inställningar.
Välj webbplatsens version under ”PHP” och aktivera opcache under ”Extensions”.
Administratören slår på HTTP/2 i webbserverns inställningar – varje webbplats med SSL-certifikat får det.',
        ],
        'hestia' => [
            'db' => 'Öppna fliken ”DB” och klicka på ”Add Database”.
Ange ett namn, en användare och ett lösenord.',
            'ext' => 'Anslut till servern via SSH.
Kör kommandot nedan.',
            'cron' => 'Öppna fliken ”CRON” och klicka på ”Add Cron Job”.',
            'speed' => 'Öppna ”Web”, redigera webbplatsen och slå på SSL med Let\'s Encrypt.
PHP-inställningar läggs i webbplatsens PHP-FPM-pool eller i .user.ini: lägg till raderna nedan och starta om PHP.
Installera Redis via SSH (apt install redis-server) och öppna det för webbplatsen bara via en socket, inte via TCP utan lösenord: då lägger installationsprogrammet webbplatsens cache där.',
        ],
        'cpanel' => [
            'db' => 'Öppna ”Database Wizard” under ”Databases”.
Skapa en databas och en användare. Kryssa i ”All privileges” i steget för behörigheter.',
            'ext' => 'Öppna ”Select PHP Version” under ”Software” och kryssa i tillägget.
Om alternativet saknas är det webbhotellets support som aktiverar tillägg – skriv till dem.',
            'cron' => 'Öppna ”Cron Jobs” under ”Advanced” och klicka på ”Add New Cron Job”.',
            'speed' => 'Öppna ”Optimize Website” under ”Software” och välj ”Compress All Content”.
OPcache och HTTP/2 ställs in av serveradministratören i WHM, ”EasyApache 4”: tillägget opcache och modulen mod_http2. På delat webbhotell, kontakta supporten.
Redis i cPanel installeras också av administratören.',
        ],
        'plesk' => [
            'db' => 'Öppna ”Databases” under ”Websites & Domains” och klicka på ”Add Database”.
Skapa en användare och ett lösenord i samma fönster.',
            'ext' => 'Öppna ”Tools & Settings” och sedan ”PHP Settings”.
Välj webbplatsens PHP-version och kryssa i tillägget på fliken ”Extensions”. Bara serverns administratör ser det här avsnittet.',
            'cron' => 'Öppna ”Scheduled Tasks” under ”Websites & Domains” och klicka på ”Add Task”.
Välj ”Cron style” under ”Run” och ange * * * * *.',
            'speed' => 'Öppna webbplatsens ”PHP”-inställningar under ”Websites & Domains” och slå på opcache.enable.
Utfärda ett SSL-certifikat för webbplatsen: med det levererar Plesk sidorna över HTTP/2 och komprimerar dem själv med brotli.
Administratören kan justera PHP och nginx i ett svep: ”Tools & Settings”, ”Performance Booster”.
Redis installeras av serveradministratören (via SSH eller med Docker-tillägget); installationsprogrammet använder det bara via en socket som är stängd för andra konton, eller med lösenord.',
        ],
        'own' => [
            'name' => 'Egen server',
            'db' => 'Anslut till servern via SSH och öppna MySQL-konsolen.
Kör kommandona nedan med ditt eget lösenord.',
            'ext' => 'Anslut till servern via SSH.
Kör kommandot nedan.',
            'cron' => 'Kör crontab -e som webbplatsens användare och lägg till raden.',
            'speed' => 'Lägg PHP-raderna nedan i en fil i mappen conf.d för ditt PHP (till exempel 99-flute.ini) och starta om PHP-FPM.
Installera Redis (apt install redis-server) och öppna det för webbplatsen bara via en socket, inte via TCP utan lösenord: då lägger installationsprogrammet webbplatsens cache där.
Slå på HTTPS och HTTP/2 i nginx eller Apache. Efter installationen visar administrationen färdiga rader för din server.',
        ],
    ],
];
