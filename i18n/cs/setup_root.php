<?php

return [
    'meta' => [
        'title' => 'Web se otevírá ze špatné složky',
        'html_lang' => 'cs',
    ],
    'lang' => [
        'label' => 'Jazyk',
        'names' => [
            'en' => 'Angličtina',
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
        'exists' => ':label už existuje a byl ponechán beze změny.',
        'no_dir' => 'Chybí složka: :dir',
        'not_writable' => 'Žádné oprávnění k zápisu: :dir',
        'write_failed' => 'Nepodařilo se zapsat :label',
        'created' => ':label vytvořen',
        'runtime_partial' => 'Některé složky selhaly: :list',
        'runtime_detail' => 'vytvořeno: :created, opraveno: :fixed',
        'runtime_ok_skip' => 'Všechny runtime složky už existují a jsou zapisovatelné',
        'runtime_created' => 'vytvořeno: :list',
        'runtime_perms' => 'oprávnění: :list',
        'no_fixes' => 'Nejsou vybrány žádné akce.',
        'unknown_fix' => 'Neznámá oprava: :id',
        'not_implemented' => 'Není implementováno',
        'skip_suffix' => ' (přeskočeno)',
        'ok_suffix' => ':id: ok',
        'skip_id' => ':id: přeskočeno',
        'err_id' => ':id: chyba',
    ],
    'ui' => [
        'h1' => 'Web se otevírá ze špatné složky',
        'lead' => 'Webový server servíruje kořen projektu. Měl by servírovat složku public.',
        'root_label' => 'Kořen webu',
        'now' => 'Server nyní servíruje',
        'copy' => 'Kopírovat',
        'check_root_w' => 'kořen projektu je zapisovatelný',
        'check_public_w' => 'public/ je zapisovatelná',
        'check_htaccess' => '.htaccess směruje do public/',
        'universal_btn' => 'Spustit web odsud',
        'universal_d' => 'Web se spustí hned, bez nutnosti měnit nastavení serveru. Uzavřené složky zůstanou uzavřené. Nastavit public jako kořen webu je ale i tak lepší volba. Tato stránka zůstává na ?flute_setup=1.',
        'universal_unsafe' => 'Tento server vydává soubory ze složky storage komukoli, kdo o ně požádá. Pokud web běží odsud, lze stáhnout logy a zálohy. Nastavte složku public jako kořen webu.',
        'bridge_done' => 'Hotovo. Otevírám web…',
        'bridge_no_app' => 'Aplikace není nainstalovaná: chybí vendor nebo public/index.php. Nejprve spusťte composer install.',
        'fix_btn' => 'Opravit automaticky',
        'fix_d' => 'Flute vytvoří chybějící soubory ve složce projektu. Existující soubory nepřepisuje.',
        'restart_d' => 'Zastavte server pomocí Ctrl+C a spusťte ho znovu se složkou public.',
        'check_again' => 'Zkontrolovat znovu',
        'tools_title' => 'Vytvořit pomocné soubory',
        'tools_sub' => 'Soubory se uloží do složky projektu. Existující soubory se nepřepisují, nastavení serveru se nemění.',
        'tools_none' => 'Není co vytvořit: soubory už existují nebo složka není zapisovatelná.',
        'apply_selected' => 'Vytvořit vybrané',
        'already' => 'už existuje',
        'no_perms' => 'žádný přístup k zápisu',
        'select_one' => 'Vyberte alespoň jeden soubor.',
        'applying' => 'Pracuji…',
        'reloading' => 'Načítání…',
        'request_fail' => 'Požadavek se nezdařil. Zkuste to znovu.',
        'done' => 'Hotovo.',
        'error' => 'Něco se pokazilo.',
        'warn_htaccess' => '.htaccess v kořeni projektu už ukazuje na public, ale server ho ignoruje. Zapněte mod_rewrite a AllowOverride All, nebo nastavte public jako kořen webu.',
        'warn_ext' => 'Chybí PHP rozšíření: :list. Zapněte je v panelu hostingu nebo v php.ini.',
        'guide_over' => 'Jak změnit kořen webu',
        'guide_change' => 'Jiný server',
        'guide_pick' => 'Vyberte server',
        'guide_general' => 'Libovolný server',
        'g_open' => 'Otevřete nastavení webu v panelu',
        'g_field' => 'Vložte tuto cestu do :field',
        'g_save' => 'Uložte a stiskněte „Zkontrolovat znovu“',
        'g_file' => 'Otevřete nastavení serveru',
        'g_code' => 'Nastavte složku public jako kořen',
        'g_restart' => 'Restartujte server',
        'g_cli_stop' => 'Zastavte server pomocí Ctrl+C',
        'g_cli_run' => 'Spusťte ho se složkou public',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => '.htaccess v kořeni projektu',
            'desc' => 'Pro Apache a LiteSpeed: přesměruje požadavky do public',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'Pro IIS: přesměruje požadavky do public',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'Pravidla adres uvnitř public',
        ],
        'runtime_dirs' => [
            'label' => 'Pracovní složky',
            'desc' => 'storage a public/uploads, zapisovatelné',
        ],
        'nginx_snippet' => [
            'label' => 'Příklad nastavení Nginx',
            'desc' => 'Soubor flute.nginx.conf.example. Sám se neaplikuje',
        ],
        'caddy_snippet' => [
            'label' => 'Příklad Caddyfile',
            'desc' => 'Soubor flute.Caddyfile.example. Sám se neaplikuje',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'Pro php -S, když nelze nastavit složku public',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'Nejběžnější; podporuje .htaccess',
            'restart' => 'Restartujte Apache z panelu :stack',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf nebo sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server, Správce IIS',
            'file' => 'Správce IIS → Weby → Základní nastavení → Fyzická cesta',
            'restart' => 'iisreset',
        ],
        'caddy' => [
            'label' => 'Caddy',
            'desc' => 'Caddyfile',
            'restart' => 'sudo systemctl reload caddy',
        ],
        'litespeed' => [
            'label' => 'LiteSpeed',
            'desc' => 'WebAdmin Console / OpenLiteSpeed',
            'file' => 'WebAdmin → Virtuální hostitelé → Obecné → Kořen dokumentů',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'Vestavěný PHP server',
            'desc' => 'php -S pro místní vývoj',
            'file' => 'Příkaz pro spuštění (terminál v kořeni projektu)',
            'restart' => 'Zastavte server (Ctrl+C) a spusťte znovu s -t public',
        ],
        'unknown' => [
            'label' => 'Jiné',
            'desc' => 'Neznámé nebo není v seznamu',
            'file' => 'Konfigurace vašeho webového serveru (virtuální hostitel)',
            'code' => 'Nastavte kořen virtuálního hostitele na:
:path',
            'restart' => 'Po uložení konfigurace restartujte webový server',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker: v compose nasměrujte webový server na /public a znovu sestavte kontejner.',
        'openserver' => 'Open Server: doména → kořenová složka → nastavte …/public (ne kořen CMS).',
        'laragon' => 'Laragon: Menu → Apache/Nginx → sites → Document Root → …/public',
        'xampp' => 'XAMPP: httpd-vhosts.conf → DocumentRoot na …/public + AllowOverride All',
        'wamp' => 'Wamp: Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP: Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Stejně jako u Laravelu: webový server musí obsluhovat pouze složku public, ne kořen projektu.',
            1 => 'V panelu obvykle stačí změnit document root; ruční úprava nginx/apache je potřeba jen zřídka.',
            2 => 'Po změně rootu web uložte. Panel si nastavení serveru přestaví sám.',
        ],
        'php_value' => ':php+ (nejlépe 8.3, pokud je k dispozici)',
        'generic_name' => 'Hostingový panel',
        'generic_hint' => 'V panelu webu změňte Document Root / kořenový adresář na :path',
        'generic_crumbs' => [
            0 => 'Weby',
            1 => 'vaše doména',
            2 => 'Nastavení',
        ],
        'generic_root' => 'Document Root (kořenový adresář)',
        'generic_php' => 'Verze PHP',
        'generic_ext' => 'Rozšíření PHP',
        'generic_notes' => [
            0 => 'Hledejte pole jako Document Root, Website directory, Running directory, Public path.',
            1 => 'Hodnota musí končit na /public.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL: sites → web → Settings → Site directory → Subdirectory → public',
            'crumbs' => [
                0 => 'Weby',
                1 => 'vaše doména',
                2 => 'Nastavení',
                3 => 'Site directory',
            ],
            'root_label' => 'Subdirectory',
            'php_label' => 'PHP → verze pro web',
            'ext_label' => 'PHP → rozšíření',
            'notes' => [
                0 => 'Site → Settings → karta „Site directory“: nastavte „Subdirectory“ na public.',
                1 => 'Site → Settings → karta „Backend (PHP, Reverse proxy, etc.)“: handler PHP-FPM a verze ≥ :php.',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk: Websites & Domains → doména → Hosting Settings → Document root → :path',
            'crumbs' => [
                0 => 'Websites & Domains',
                1 => 'doména',
                2 => 'Hosting & DNS',
                3 => 'Hosting Settings',
            ],
            'root_label' => 'Document root',
            'php_label' => 'Verze PHP',
            'ext_label' => 'Nastavení / rozšíření PHP',
            'notes' => [
                0 => 'Hosting Settings → Document root: vyberte složku public (nebo zadejte …/public).',
                1 => 'PHP: „FPM application served by nginx“ (nebo Apache+FPM) a verze ≥ :php.',
                2 => 'Nenastavujte open_basedir tak těsně, aby odřízl storage/ a vendor/.',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel: Domains → doména → Document Root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'vaše doména / subdoména',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Select PHP Version (MultiPHP / CloudLinux Selector)',
            'ext_label' => 'Rozšíření v Select PHP Version',
            'notes' => [
                0 => 'Domains → tužka u Document Root → nastavte …/public (ne kořen CMS v public_html).',
                1 => 'Pokud primární doméně nelze změnit root, umístěte CMS nad public_html a namapujte public_html = public, nebo použijte subdoménu s Document Root = …/public.',
                2 => 'Select PHP Version → Extensions: zapněte požadované moduly; vyhněte se zastaralému PHP 7.',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin: Domain Setup → Document Root → :path',
            'crumbs' => [
                0 => 'Account Manager',
                1 => 'Domain Setup',
                2 => 'doména',
            ],
            'root_label' => 'Document Root / cesta public_html',
            'php_label' => 'PHP Version Selector',
            'ext_label' => 'Rozšíření PHP (CustomBuild / PHP Settings)',
            'notes' => [
                0 => 'Preferujte vytvoření domény/subdomény s Document Root už na …/public.',
                1 => 'PHP-FPM + verze ≥ :php v PHP Settings.',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager: WWW → WWW-domény → Adresář → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'WWW-domény',
                2 => 'doména',
                3 => 'Upravit',
            ],
            'root_label' => 'Domovský adresář / Adresář',
            'php_label' => 'Verze PHP / režim (PHP-FPM)',
            'ext_label' => 'Nastavení PHP → moduly',
            'notes' => [
                0 => 'Jako v návodech pro Laravel na ISPmanager: adresář webu = public, režim PHP = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'Při vytváření domény nastavte jako domovský adresář rovnou …/public.',
                2 => 'Composer/CLI případně spouštějte z kořene projektu (o úroveň výš než public).',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP: Web → Upravit → Vlastní kořenový adresář → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'doména',
                2 => 'Upravit',
            ],
            'root_label' => 'Vlastní kořenový adresář / Document Root',
            'php_label' => 'Šablona backendu / verze PHP',
            'ext_label' => 'Moduly PHP',
            'notes' => [
                0 => 'Upravit doménu → zapnout Vlastní kořenový adresář → Adresář = public (nebo celá cesta …/public).',
                1 => 'Backend: PHP-FPM ≥ :php.',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP: Web → Upravit doménu → Document Root → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'doména',
                2 => 'Upravit',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Verze PHP / šablona',
            'ext_label' => 'Moduly PHP',
            'notes' => [
                0 => 'Nastavte Document Root na …/public a uložte. Nastavení serveru se aktualizují samo.',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel: Web → Nastavení → Spouštěcí adresář / adresář webu → public',
            'crumbs' => [
                0 => 'Web',
                1 => 'Nastavení',
                2 => 'Adresář webu',
            ],
            'root_label' => 'Adresář webu + spouštěcí adresář',
            'php_label' => 'Verze PHP',
            'ext_label' => 'Obchod s aplikacemi / rozšíření PHP',
            'notes' => [
                0 => 'Adresář webu = kořen CMS; spouštěcí adresář = /public (typický vzor Laravelu v aaPanelu).',
                1 => 'Nebo nastavte adresář webu rovnou na …/public.',
                2 => 'Obchod se softwarem → PHP → Nainstalovat rozšíření: intl, fileinfo, pdo, zip, gmp, bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel: Weby → Spravovat → Změnit kořen → :path',
            'crumbs' => [
                0 => 'Weby',
                1 => 'Seznam webů',
                2 => 'Spravovat',
                3 => 'Rewrite / Cesta',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Verze PHP (Select PHP)',
            'ext_label' => 'Rozšíření PHP (LiteSpeed / lsphp)',
            'notes' => [
                0 => 'Spravovat → Změnit Document Root na …/public.',
                1 => 'Select PHP → lsphp ≥ :php.',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel: Weby → Kořenový adresář → :path',
            'crumbs' => [
                0 => 'Weby',
                1 => 'web',
                2 => 'Nastavení',
            ],
            'root_label' => 'Kořenový adresář',
            'php_label' => 'Verze PHP',
            'ext_label' => 'Rozšíření PHP',
            'notes' => [
                0 => 'Kořenový adresář = …/public (CloudPanel vytvoří vhost).',
                1 => 'Verze PHP ≥ :php s požadovanými rozšířeními v nastavení webu.',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig: Weby → Web → Kořenový adresář → :path',
            'crumbs' => [
                0 => 'Weby',
                1 => 'Web',
                2 => 'Možnosti / Základní',
            ],
            'root_label' => 'Kořenový adresář dokumentů',
            'php_label' => 'Verze PHP / PHP-FPM',
            'ext_label' => 'Nastavení PHP',
            'notes' => [
                0 => 'Kořenový adresář dokumentů → …/public, PHP-FPM zapnuto. Žádné konfigurace k úpravě.',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP: Domény → Kořenový adresář dokumentů → :path',
            'crumbs' => [
                0 => 'Domény',
                1 => 'Seznam domén',
                2 => 'Upravit',
            ],
            'root_label' => 'Kořenový adresář dokumentů',
            'php_label' => 'Výběr PHP',
            'ext_label' => 'Moduly PHP',
            'notes' => [
                0 => 'Kořenový adresář dokumentů → …/public, Výběr PHP ≥ :php.',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin: Konfigurovat web → Kořenový adresář dokumentů → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'Služby',
                2 => 'Konfigurovat web',
            ],
            'root_label' => 'Kořenový adresář dokumentů',
            'php_label' => 'Verze PHP / Režim spouštění',
            'ext_label' => 'Konfigurace PHP',
            'notes' => [
                0 => 'Konfigurovat web → Kořenový adresář dokumentů = …/public; režim PHP-FPM.',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud: Webová aplikace → Veřejná cesta → public',
            'crumbs' => [
                0 => 'Webové aplikace',
                1 => 'app',
                2 => 'Nastavení',
            ],
            'root_label' => 'Veřejná cesta',
            'php_label' => 'Verze PHP',
            'ext_label' => 'Rozšíření PHP',
            'notes' => [
                0 => 'Jako Laravel na RunCloud: kořen aplikace = kořen CMS, Veřejná cesta = public.',
                1 => 'Nenechávejte Kořenový adresář dokumentů na kořeni repozitáře bez Veřejné cesty.',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot: Aplikace → veřejná složka → public',
            'crumbs' => [
                0 => 'Aplikace',
                1 => 'app',
                2 => 'Nastavení',
            ],
            'root_label' => 'Kořen aplikace / veřejná složka',
            'php_label' => 'Verze PHP',
            'ext_label' => 'Rozšíření PHP',
            'notes' => [
                0 => 'Veřejná složka = public (standard pro aplikace ve stylu Laravel).',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor: Domény → Kořenový adresář dokumentů → :path',
            'crumbs' => [
                0 => 'Domény',
                1 => 'doména',
                2 => 'Nastavení',
            ],
            'root_label' => 'Kořenový adresář dokumentů',
            'php_label' => 'Konfigurace PHP',
            'ext_label' => 'Rozšíření PHP',
            'notes' => [
                0 => 'Kořenový adresář dokumentů = …/public.',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP: WWW → Kořenový adresář dokumentů → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'doména',
                2 => 'Nastavení',
            ],
            'root_label' => 'Kořenový adresář dokumentů',
            'php_label' => 'Verze PHP',
            'ext_label' => 'Moduly PHP',
            'notes' => [
                0 => 'Kořenový adresář dokumentů = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Nápověda',
        'nav_check' => 'Kontrola serveru',
        'nav_diag' => 'Diagnostika',
        'nav_docs' => 'Dokumentace',
        'nav_community' => 'Komunita',
        'nav_support' => 'Kontaktovat podporu',
        'help_title' => 'Potřebujete pomoc?',
        'help_text' => 'Pokud vám tento návod nepomohl, kontaktujte podporu.',
        'help_btn' => 'Kontaktovat podporu',
        'crumb_docs' => 'Dokumentace',
        'crumb_root' => 'Document Root',
        'tag_shared' => 'Sdílený hosting',
        'tag_vhost' => 'Virtuální host',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Lokální vývoj',
        'tag_container' => 'Kontejner',
        'qa_title' => 'Rychlé akce',
        'qa_fix' => 'Automatická oprava',
        'qa_fix_d' => 'Flute se pokusí vytvořit pomocné soubory v projektu',
        'qa_guide' => 'Podrobný návod',
        'qa_guide_d' => 'Detailní kroky se snímky obrazovky',
        'qa_copy' => 'Kopírovat zprávu',
        'qa_copy_d' => 'Pro podporu hostingu / technický tým',
        'pick_title' => 'Vyberte typ serveru',
        'pick_sub' => 'Návod bude odpovídat panelu nebo prostředí, které používáte.',
        'pick_hint' => 'Nevíte, co vybrat?',
        'pick_auto' => 'Zjistit automaticky',
        'checklist_title' => 'Kontrolní seznam Document Root',
        'checklist_sub' => 'Dokončete kroky v pořadí. Přibližně 2–3 minuty.',
        'checklist_note' => 'Po uložení změn může několik sekund trvat, než je server použije.',
        'status_done' => 'Hotovo',
        'status_fail' => 'Vyžaduje pozornost',
        'status_progress' => 'Probíhá',
        'status_wait' => 'Čeká',
        'back_hub' => 'Všechny servery',
        'step_n' => 'Krok :n z :total',
        'finish' => 'Dokončit a zkontrolovat web',
        'tip_path' => 'Cesta musí končit na public:',
        'php_hint' => '8.2+',
        'shot_login_title' => 'Přihlaste se do :panel',
        'shot_root_title' => 'Nastavte Document Root na public',
        'shot_save_title' => 'Uložit změny',
        'shot_save_d' => 'Klikněte na Uložit a počkejte několik sekund.',
        'shot_check_title' => 'Otevřete svůj web',
        'shot_check_d' => 'Tato stránka nastavení by měla zmizet, pokud je Document Root správně.',
        'check' => [
            1 => [
                't' => 'Zjistit server',
                'd' => 'Typ serveru zjištěn',
            ],
            2 => [
                't' => 'Získat cestu',
                'd' => 'cesta public je připravena ke zkopírování',
            ],
            3 => [
                't' => 'Otevřít hostingový panel',
                'd' => 'Přihlaste se a otevřete nastavení webu',
            ],
            4 => [
                't' => 'Změnit Document Root',
                'd' => 'Nasměrujte jej na složku public',
            ],
            5 => [
                't' => 'Uložit změny',
                'd' => 'Klikněte v panelu na Uložit',
            ],
            6 => [
                't' => 'Ověřit web',
                'd' => 'Obnovte stránku a ověřte, že web funguje',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Přihlaste se do panelu',
                    'd' => 'Otevřete v prohlížeči ovládací panel hostingu.',
                ],
                2 => [
                    't' => 'Otevřete Domény / Weby',
                    'd' => 'Najděte sekci se seznamem vašich webů nebo domén.',
                ],
                3 => [
                    't' => 'Otevřete doménu',
                    'd' => 'Vyberte doménu a klikněte na Spravovat / Upravit / Nastavení.',
                ],
                4 => [
                    't' => 'Změnit Document Root',
                    'd' => 'Nastavte kořenovou složku na :path',
                ],
                5 => [
                    't' => 'Uložit změny',
                    'd' => 'Klikněte na Uložit a počkejte několik sekund.',
                ],
                6 => [
                    't' => 'Zkontrolujte web',
                    'd' => 'Vraťte se sem a klikněte na „Zkontrolovat znovu“. Tato stránka by měla zmizet.',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'Přihlaste se do cPanelu',
                    'd' => 'Otevřete dashboard cPanelu u svého poskytovatele hostingu.',
                ],
                2 => [
                    't' => 'Přejděte do Domains',
                    'd' => 'Najděte Domains (nebo Addon Domains / Subdomains).',
                ],
                3 => [
                    't' => 'Otevřete doménu',
                    'd' => 'V seznamu klikněte u své domény na Manage.',
                ],
                4 => [
                    't' => 'Změňte Document Root',
                    'd' => 'Nastavte Document Root na :path (musí končit na public).',
                ],
                5 => [
                    't' => 'Uložit',
                    'd' => 'Uložte nastavení domény.',
                ],
                6 => [
                    't' => 'Ověřte',
                    'd' => 'Znovu načtěte web. Tato chybová stránka by měla zmizet.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'Přihlaste se do ISPmanageru',
                    'd' => 'Otevřete ISPmanager v prohlížeči.',
                ],
                2 => [
                    't' => 'WWW → WWW-domény',
                    'd' => 'Otevřete seznam webů.',
                ],
                3 => [
                    't' => 'Upravte doménu',
                    'd' => 'Vyberte doménu a otevřete nastavení.',
                ],
                4 => [
                    't' => 'Domovský adresář',
                    'd' => 'Nastavte adresář webu na :path',
                ],
                5 => [
                    't' => 'Uložit',
                    'd' => 'Uložte a použijte změny.',
                ],
                6 => [
                    't' => 'Ověřte',
                    'd' => 'Znovu načtěte web a ověřte, že funguje.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Přihlaste se do Plesku',
                    'd' => 'Otevřete panel Plesk.',
                ],
                2 => [
                    't' => 'Websites & Domains',
                    'd' => 'Otevřete seznam domén.',
                ],
                3 => [
                    't' => 'Hosting Settings',
                    'd' => 'Otevřete Hosting Settings pro doménu.',
                ],
                4 => [
                    't' => 'Document root',
                    'd' => 'Nastavte Document root na :path',
                ],
                5 => [
                    't' => 'Použít / OK',
                    'd' => 'Uložte nastavení hostingu.',
                ],
                6 => [
                    't' => 'Ověřte',
                    'd' => 'Znovu načtěte web.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'Přihlaste se do FASTPANELU',
                    'd' => 'Otevřete FASTPANEL v prohlížeči.',
                ],
                2 => [
                    't' => 'Sites',
                    'd' => 'Otevřete seznam webů.',
                ],
                3 => [
                    't' => 'Nastavení webu',
                    'd' => 'Otevřete Settings → Basic pro web.',
                ],
                4 => [
                    't' => 'Document root',
                    'd' => 'Nastavte „Document root / Корневая директория“ na :path',
                ],
                5 => [
                    't' => 'Uložit',
                    'd' => 'Uložte nastavení webu.',
                ],
                6 => [
                    't' => 'Ověřte',
                    'd' => 'Znovu načtěte web.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'Přihlaste se do DirectAdminu',
                    'd' => 'Otevřete DirectAdmin.',
                ],
                2 => [
                    't' => 'Domain Setup',
                    'd' => 'Otevřete Account Manager → Domain Setup.',
                ],
                3 => [
                    't' => 'Vyberte doménu',
                    'd' => 'Otevřete doménu, kterou chcete opravit.',
                ],
                4 => [
                    't' => 'Document Root',
                    'd' => 'Nastavte Document Root na :path',
                ],
                5 => [
                    't' => 'Uložit',
                    'd' => 'Uložit nastavení domény.',
                ],
                6 => [
                    't' => 'Ověřit',
                    'd' => 'Znovu načíst web.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Otevřít konfiguraci Apache',
                    'd' => 'Upravte virtuální host (httpd.conf / sites-available).',
                ],
                2 => [
                    't' => 'Najděte DocumentRoot',
                    'd' => 'Najděte DocumentRoot a Directory pro tento web.',
                ],
                3 => [
                    't' => 'Nastavte cestu na public',
                    'd' => 'DocumentRoot musí být :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Nastavte AllowOverride All pro daný Directory, pokud používáte .htaccess.',
                ],
                5 => [
                    't' => 'Restartovat Apache',
                    'd' => 'Restartujte nebo znovu načtěte Apache.',
                ],
                6 => [
                    't' => 'Ověřit',
                    'd' => 'Znovu načtěte web v prohlížeči.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'Otevřít konfiguraci nginx',
                    'd' => 'Upravte server blok pro tento web.',
                ],
                2 => [
                    't' => 'Najděte root',
                    'd' => 'Najděte direktivu root.',
                ],
                3 => [
                    't' => 'Nastavte root na public',
                    'd' => 'root musí být :path',
                ],
                4 => [
                    't' => 'Umístění PHP',
                    'd' => 'Ponechte fastcgi SCRIPT_FILENAME ukazující na public index.php.',
                ],
                5 => [
                    't' => 'Znovu načíst nginx',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Ověřit',
                    'd' => 'Znovu načtěte web.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'Otevřít Správce IIS',
                    'd' => 'Spusťte Internet Information Services Manager.',
                ],
                2 => [
                    't' => 'Vyberte web',
                    'd' => 'Zvolte svůj web v části Sites.',
                ],
                3 => [
                    't' => 'Základní nastavení',
                    'd' => 'Otevřete Základní nastavení → Fyzická cesta.',
                ],
                4 => [
                    't' => 'Nastavte fyzickou cestu',
                    'd' => 'Namiřte ji na :path',
                ],
                5 => [
                    't' => 'Použít',
                    'd' => 'Uložte a v případě potřeby spusťte iisreset.',
                ],
                6 => [
                    't' => 'Ověřit',
                    'd' => 'Znovu načtěte web.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Otevřít Laragon',
                    'd' => 'Otevřete aplikaci Laragon v oznamovací oblasti.',
                ],
                2 => [
                    't' => 'Sites / Menu',
                    'd' => 'Otevřete Apache/Nginx → sites nebo menu projektu.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Nastavte Document Root na složku public.',
                ],
                4 => [
                    't' => 'Cesta',
                    'd' => 'Použijte :path',
                ],
                5 => [
                    't' => 'Znovu načíst služby',
                    'd' => 'Znovu načtěte Apache/Nginx z Laragonu.',
                ],
                6 => [
                    't' => 'Ověřit',
                    'd' => 'Znovu otevřete URL webu.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'Otevřít OpenServer',
                    'd' => 'Otevřete ovládací panel Open Server.',
                ],
                2 => [
                    't' => 'Domény',
                    'd' => 'Otevřete nastavení domén pro tento projekt.',
                ],
                3 => [
                    't' => 'Kořenová složka',
                    'd' => 'Nastavte kořenovou složku webu.',
                ],
                4 => [
                    't' => 'Použijte public',
                    'd' => 'Kořen musí být :path',
                ],
                5 => [
                    't' => 'Uložit a restartovat',
                    'd' => 'Uložit a restartovat moduly serveru.',
                ],
                6 => [
                    't' => 'Ověřit',
                    'd' => 'Znovu načíst web.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'Otevřít konfiguraci XAMPP',
                    'd' => 'Upravte httpd-vhosts.conf (nebo použijte UI pro vhosty).',
                ],
                2 => [
                    't' => 'Najděte vhost',
                    'd' => 'Najděte VirtualHost pro tento web.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'Nastavte DocumentRoot na :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All uvnitř Directory.',
                ],
                5 => [
                    't' => 'Restartovat Apache',
                    'd' => 'Restartujte Apache z ovládacího panelu XAMPP.',
                ],
                6 => [
                    't' => 'Ověřit',
                    'd' => 'Znovu načíst web.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'Otevřít konfiguraci compose / image',
                    'd' => 'Najděte, kde je nastaven document root webového serveru.',
                ],
                2 => [
                    't' => 'Nasměrovat na public',
                    'd' => 'Připojte nebo nastavte root na adresář public.',
                ],
                3 => [
                    't' => 'Cesta',
                    'd' => 'Uvnitř kontejneru to obvykle bývá /var/www/html/public nebo :path',
                ],
                4 => [
                    't' => 'Znovu sestavit / vytvořit',
                    'd' => 'Znovu vytvořte kontejner, aby se změna projevila.',
                ],
                5 => [
                    't' => 'Zkontrolovat logy',
                    'd' => 'Ujistěte se, že nginx/apache startuje bez chyb.',
                ],
                6 => [
                    't' => 'Ověřit',
                    'd' => 'Otevřete URL webu.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Otevřete terminál',
                    'd' => 'Přejděte do složky projektu (kde je tento index.php).',
                ],
                2 => [
                    't' => 'Spusťte s -t public',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'Neservírujte kořen projektu',
                    'd' => 'Bez -t public uvidíte tuto chybovou stránku.',
                ],
                4 => [
                    't' => 'Volitelný router',
                    'd' => 'V případě potřeby: php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'Otevřete URL',
                    'd' => 'Navštivte http://127.0.0.1:8080',
                ],
                6 => [
                    't' => 'Ověřit',
                    'd' => 'Tato stránka nastavení by se neměla zobrazovat.',
                ],
            ],
        ],
    ],
];
