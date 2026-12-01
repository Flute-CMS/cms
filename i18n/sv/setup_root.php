<?php

return [
    'meta' => [
        'title' => 'Webbplatsen öppnas från fel mapp',
        'html_lang' => 'sv',
    ],
    'lang' => [
        'label' => 'Språk',
        'names' => [
            'en' => 'English',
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
        'exists' => ':label finns redan och lämnades oförändrad.',
        'no_dir' => 'Mappen saknas: :dir',
        'not_writable' => 'Ingen skrivbehörighet: :dir',
        'write_failed' => 'Det gick inte att skriva :label',
        'created' => ':label skapades',
        'runtime_partial' => 'Vissa mappar misslyckades: :list',
        'runtime_detail' => 'skapade: :created, åtgärdade: :fixed',
        'runtime_ok_skip' => 'Alla körtidsmappar finns redan och är skrivbara',
        'runtime_created' => 'skapade: :list',
        'runtime_perms' => 'behörigheter: :list',
        'no_fixes' => 'Inga åtgärder valda.',
        'unknown_fix' => 'Okänd åtgärd: :id',
        'not_implemented' => 'Inte implementerad',
        'skip_suffix' => ' (överhoppad)',
        'ok_suffix' => ':id: ok',
        'skip_id' => ':id: överhoppad',
        'err_id' => ':id: fel',
    ],
    'ui' => [
        'h1' => 'Webbplatsen öppnas från fel mapp',
        'lead' => 'Webbservern serverar projektets rotmapp. Den bör servera public-mappen.',
        'root_label' => 'Webbplatsens rot',
        'now' => 'Servern serverar nu',
        'copy' => 'Kopiera',
        'check_root_w' => 'projektets rotmapp är skrivbar',
        'check_public_w' => 'public/ är skrivbar',
        'check_htaccess' => '.htaccess dirigerar till public/',
        'universal_btn' => 'Kör webbplatsen härifrån',
        'universal_d' => 'Webbplatsen startar direkt, utan att några serverinställningar behöver ändras. Stängda mappar förblir stängda. Att senare ange public som webbplatsens rot är fortfarande det bättre alternativet. Den här sidan finns kvar på ?flute_setup=1.',
        'universal_unsafe' => 'Den här servern lämnar ut filer från storage-mappen till vem som helst som frågar. Om webbplatsen körs härifrån kan loggar och säkerhetskopior laddas ner. Ange public-mappen som webbplatsens rot.',
        'bridge_done' => 'Klart. Öppnar webbplatsen…',
        'bridge_no_app' => 'Appen är inte installerad: vendor eller public/index.php saknas. Kör composer install först.',
        'fix_btn' => 'Åtgärda automatiskt',
        'fix_d' => 'Flute skapar de saknade filerna i projektmappen. Befintliga filer skrivs inte över.',
        'restart_d' => 'Stoppa servern med Ctrl+C och starta den igen med public-mappen.',
        'check_again' => 'Kontrollera igen',
        'tools_title' => 'Skapa hjälpfiler',
        'tools_sub' => 'Filerna läggs i projektmappen. Befintliga filer skrivs inte över och serverinställningarna ändras inte.',
        'tools_none' => 'Inget att skapa: filerna finns redan eller så är mappen inte skrivbar.',
        'apply_selected' => 'Skapa valda',
        'already' => 'finns redan',
        'no_perms' => 'ingen skrivbehörighet',
        'select_one' => 'Välj minst en fil.',
        'applying' => 'Arbetar…',
        'reloading' => 'Laddar om…',
        'request_fail' => 'Begäran misslyckades. Försök igen.',
        'done' => 'Klart.',
        'error' => 'Något gick fel.',
        'warn_htaccess' => '.htaccess i projektroten pekar redan på public, men servern ignorerar den. Aktivera mod_rewrite och AllowOverride All, eller ange public som webbplatsrot.',
        'warn_ext' => 'PHP-tillägg saknas: :list. Aktivera dem i kontrollpanelen eller i php.ini.',
        'guide_over' => 'Så här ändrar du webbplatsroten',
        'guide_change' => 'En annan server',
        'guide_pick' => 'Välj en server',
        'guide_general' => 'Vilken server som helst',
        'g_open' => 'Öppna webbplatsinställningarna i panelen',
        'g_field' => 'Ange den här sökvägen i :field',
        'g_save' => 'Spara och tryck på ”Kontrollera igen”',
        'g_file' => 'Öppna serverinställningarna',
        'g_code' => 'Ange public-mappen som rot',
        'g_restart' => 'Starta om servern',
        'g_cli_stop' => 'Stoppa servern med Ctrl+C',
        'g_cli_run' => 'Starta den med public-mappen',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => '.htaccess i projektroten',
            'desc' => 'För Apache och LiteSpeed: skickar begäranden till public',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'För IIS: skickar begäranden till public',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'Adressregler inuti public',
        ],
        'runtime_dirs' => [
            'label' => 'Arbetsmappar',
            'desc' => 'storage och public/uploads, skrivbara',
        ],
        'nginx_snippet' => [
            'label' => 'Exempel på Nginx-inställningar',
            'desc' => 'Filen flute.nginx.conf.example. Den tillämpas inte automatiskt',
        ],
        'caddy_snippet' => [
            'label' => 'Exempel på Caddyfile',
            'desc' => 'Filen flute.Caddyfile.example. Den tillämpas inte automatiskt',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'För php -S när public-mappen inte kan anges',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'Vanligast; stöder .htaccess',
            'restart' => 'Starta om Apache från panelen :stack',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf eller sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server, IIS Manager',
            'file' => 'IIS Manager → Sites → Basic Settings → Physical path',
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
            'file' => 'WebAdmin → Virtual Hosts → General → Document Root',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'PHP inbyggd',
            'desc' => 'php -S för lokal utveckling',
            'file' => 'Startkommando (terminal i projektroten)',
            'restart' => 'Stoppa servern (Ctrl+C) och starta igen med -t public',
        ],
        'unknown' => [
            'label' => 'Övrigt',
            'desc' => 'Okänd eller inte i listan',
            'file' => 'Din webbserverkonfiguration (virtuell host)',
            'code' => 'Ange den virtuella hostens rot till:
:path',
            'restart' => 'Starta om webbservern efter att du sparat konfigurationen',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker: peka webbservern mot /public i compose och bygg om containern.',
        'openserver' => 'Open Server: domän → rotmapp → ange …/public (inte CMS-roten).',
        'laragon' => 'Laragon: Meny → Apache/Nginx → sites → Document Root → …/public',
        'xampp' => 'XAMPP: httpd-vhosts.conf → DocumentRoot till …/public + AllowOverride All',
        'wamp' => 'Wamp: Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP: Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Som Laravel: webbservern får bara servera public-mappen, inte projektroten.',
            1 => 'I panelen räcker det oftast att ändra document root; det är sällan man behöver redigera nginx/apache för hand.',
            2 => 'Spara webbplatsen efter att du ändrat roten. Panelen bygger om serverinställningarna själv.',
        ],
        'php_value' => ':php+ (8.3 föredras om det finns)',
        'generic_name' => 'Hostingpanel',
        'generic_hint' => 'Ändra Document Root / rotkatalog till :path i webbplatsens panel',
        'generic_crumbs' => [
            0 => 'Webbplatser',
            1 => 'din domän',
            2 => 'Inställningar',
        ],
        'generic_root' => 'Document Root (rotkatalog)',
        'generic_php' => 'PHP-version',
        'generic_ext' => 'PHP-tillägg',
        'generic_notes' => [
            0 => 'Leta efter ett fält som Document Root, Website directory, Running directory eller Public path.',
            1 => 'Värdet måste sluta med /public.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL: sites → webbplats → Settings → Site directory → Subdirectory → public',
            'crumbs' => [
                0 => 'Webbplatser',
                1 => 'din domän',
                2 => 'Inställningar',
                3 => 'Site directory',
            ],
            'root_label' => 'Subdirectory',
            'php_label' => 'PHP → version för webbplatsen',
            'ext_label' => 'PHP → tillägg',
            'notes' => [
                0 => 'Site → Settings → fliken “Site directory”: ställ in “Subdirectory” på public.',
                1 => 'Site → Settings → fliken “Backend (PHP, Reverse proxy, etc.)”: PHP-FPM-hanteraren och version ≥ :php.',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk: Websites & Domains → domän → Hosting Settings → Document root → :path',
            'crumbs' => [
                0 => 'Websites & Domains',
                1 => 'domän',
                2 => 'Hosting & DNS',
                3 => 'Hosting Settings',
            ],
            'root_label' => 'Document root',
            'php_label' => 'PHP-version',
            'ext_label' => 'PHP-inställningar / tillägg',
            'notes' => [
                0 => 'Hosting Settings → Document root: välj public-mappen (eller skriv …/public).',
                1 => 'PHP: “FPM application served by nginx” (eller Apache+FPM) och version ≥ :php.',
                2 => 'Ställ inte open_basedir så snävt att storage/ och vendor/ stängs ute.',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel: Domains → domän → Document Root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'din domän / underdomän',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Select PHP Version (MultiPHP / CloudLinux Selector)',
            'ext_label' => 'Tillägg i Select PHP Version',
            'notes' => [
                0 => 'Domains → pennan bredvid Document Root → ange …/public (inte CMS-roten i public_html).',
                1 => 'Om primärdomänen inte kan byta rot, placera CMS:et ovanför public_html och mappa public_html = public, eller använd en underdomän med Document Root = …/public.',
                2 => 'Select PHP Version → Extensions: aktivera nödvändiga moduler; undvik gamla PHP 7.',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin: Domain Setup → Document Root → :path',
            'crumbs' => [
                0 => 'Account Manager',
                1 => 'Domain Setup',
                2 => 'domän',
            ],
            'root_label' => 'Document Root / public_html-sökväg',
            'php_label' => 'PHP Version Selector',
            'ext_label' => 'PHP-tillägg (CustomBuild / PHP Settings)',
            'notes' => [
                0 => 'Skapa helst en domän/underdomän med Document Root redan på …/public.',
                1 => 'PHP-FPM + version ≥ :php i PHP Settings.',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager: WWW → WWW-domäner → Katalog → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'WWW-domäner',
                2 => 'domän',
                3 => 'Redigera',
            ],
            'root_label' => 'Hemkatalog / Katalog',
            'php_label' => 'PHP-version / läge (PHP-FPM)',
            'ext_label' => 'PHP-inställningar → moduler',
            'notes' => [
                0 => 'Som i Laravel-guider för ISPmanager: webbplatskatalog = public, PHP-läge = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'Ange …/public som hemkatalog direkt när du skapar domänen.',
                2 => 'Kör Composer/CLI vid behov från projektets rot (en nivå ovanför public).',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP: Web → Redigera → Anpassad dokumentrot → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domän',
                2 => 'Redigera',
            ],
            'root_label' => 'Anpassad dokumentrot / Document Root',
            'php_label' => 'Backend-mall / PHP-version',
            'ext_label' => 'PHP-moduler',
            'notes' => [
                0 => 'Redigera domän → aktivera Anpassad dokumentrot → Katalog = public (eller full sökväg …/public).',
                1 => 'Backend: PHP-FPM ≥ :php.',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP: Web → Redigera domän → Dokumentrot → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domän',
                2 => 'Redigera',
            ],
            'root_label' => 'Dokumentrot',
            'php_label' => 'PHP-version / mall',
            'ext_label' => 'PHP-moduler',
            'notes' => [
                0 => 'Ange Dokumentrot till …/public och spara. Serverinställningarna uppdateras automatiskt.',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel: Webbplats → Inställningar → Körningskatalog / webbplatskatalog → public',
            'crumbs' => [
                0 => 'Webbplats',
                1 => 'Inställningar',
                2 => 'Webbplatskatalog',
            ],
            'root_label' => 'Webbplatskatalog + Körningskatalog',
            'php_label' => 'PHP-version',
            'ext_label' => 'App Store / PHP-tillägg',
            'notes' => [
                0 => 'Webbplatskatalog = CMS-rot; Körningskatalog = /public (vanligt Laravel-mönster i aaPanel).',
                1 => 'Eller ange Webbplatskatalog direkt till …/public.',
                2 => 'Software Store → PHP → Installera tillägg: intl, fileinfo, pdo, zip, gmp, bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel: Webbplatser → Hantera → Ändra rot → :path',
            'crumbs' => [
                0 => 'Webbplatser',
                1 => 'Lista webbplatser',
                2 => 'Hantera',
                3 => 'Rewrite / Sökväg',
            ],
            'root_label' => 'Dokumentrot',
            'php_label' => 'PHP-version (Välj PHP)',
            'ext_label' => 'PHP-tillägg (LiteSpeed / lsphp)',
            'notes' => [
                0 => 'Hantera → Ändra dokumentrot till …/public.',
                1 => 'Välj PHP → lsphp ≥ :php.',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel: Webbplatser → Rotkatalog → :path',
            'crumbs' => [
                0 => 'Webbplatser',
                1 => 'webbplats',
                2 => 'Inställningar',
            ],
            'root_label' => 'Rotkatalog',
            'php_label' => 'PHP-version',
            'ext_label' => 'PHP-tillägg',
            'notes' => [
                0 => 'Rotkatalog = …/public (CloudPanel bygger vhosten).',
                1 => 'PHP-version ≥ :php med nödvändiga tillägg i webbplatsinställningarna.',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig: Webbplatser → Webbplats → Dokumentrot → :path',
            'crumbs' => [
                0 => 'Webbplatser',
                1 => 'Webbplats',
                2 => 'Alternativ / Grundläggande',
            ],
            'root_label' => 'Dokumentrot',
            'php_label' => 'PHP-version / PHP-FPM',
            'ext_label' => 'PHP-inställningar',
            'notes' => [
                0 => 'Dokumentrot → …/public, PHP-FPM på. Inga konfigurationer att redigera.',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP: Domains → Document Root → :path',
            'crumbs' => [
                0 => 'Domäner',
                1 => 'Lista domäner',
                2 => 'Redigera',
            ],
            'root_label' => 'Dokumentrot',
            'php_label' => 'PHP-väljare',
            'ext_label' => 'PHP-moduler',
            'notes' => [
                0 => 'Dokumentrot → …/public, PHP-väljare ≥ :php.',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin: Configure Website → Document Root → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'Tjänster',
                2 => 'Konfigurera webbplats',
            ],
            'root_label' => 'Dokumentrot',
            'php_label' => 'PHP-version / körningsläge',
            'ext_label' => 'PHP-konfiguration',
            'notes' => [
                0 => 'Konfigurera webbplats → Dokumentrot = …/public; PHP-FPM-läge.',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud: Web Application → Public Path → public',
            'crumbs' => [
                0 => 'Webbapplikationer',
                1 => 'app',
                2 => 'Inställningar',
            ],
            'root_label' => 'Publik sökväg',
            'php_label' => 'PHP-version',
            'ext_label' => 'PHP-tillägg',
            'notes' => [
                0 => 'Som Laravel på RunCloud: approt = CMS-rot, Public Path = public.',
                1 => 'Lämna inte Dokumentrot på repots rot utan Public Path.',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot: Apps → public folder → public',
            'crumbs' => [
                0 => 'Appar',
                1 => 'app',
                2 => 'Inställningar',
            ],
            'root_label' => 'Approt / publik mapp',
            'php_label' => 'PHP-version',
            'ext_label' => 'PHP-tillägg',
            'notes' => [
                0 => 'Publik mapp = public (standard för Laravel-liknande appar).',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor: Domains → Document root → :path',
            'crumbs' => [
                0 => 'Domäner',
                1 => 'domän',
                2 => 'Inställningar',
            ],
            'root_label' => 'Dokumentrot',
            'php_label' => 'PHP-konfiguration',
            'ext_label' => 'PHP-tillägg',
            'notes' => [
                0 => 'Dokumentrot = …/public.',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP: WWW → Document root → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'domän',
                2 => 'Inställningar',
            ],
            'root_label' => 'Dokumentrot',
            'php_label' => 'PHP-version',
            'ext_label' => 'PHP-moduler',
            'notes' => [
                0 => 'Dokumentrot = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Hjälp',
        'nav_check' => 'Serverkontroll',
        'nav_diag' => 'Diagnostik',
        'nav_docs' => 'Dokumentation',
        'nav_community' => 'Community',
        'nav_support' => 'Kontakta support',
        'help_title' => 'Behöver du hjälp?',
        'help_text' => 'Om den här guiden inte hjälpte, kontakta supporten.',
        'help_btn' => 'Kontakta supporten',
        'crumb_docs' => 'Dokumentation',
        'crumb_root' => 'Dokumentrot',
        'tag_shared' => 'Delad hosting',
        'tag_vhost' => 'Virtuell host',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Lokal utveckling',
        'tag_container' => 'Container',
        'qa_title' => 'Snabbåtgärder',
        'qa_fix' => 'Automatisk åtgärd',
        'qa_fix_d' => 'Flute försöker skapa hjälpfiler i projektet',
        'qa_guide' => 'Steg-för-steg-guide',
        'qa_guide_d' => 'Detaljerade steg med skärmbilder',
        'qa_copy' => 'Kopiera meddelande',
        'qa_copy_d' => 'För hostingens support / teknikteam',
        'pick_title' => 'Välj din servertyp',
        'pick_sub' => 'Guiden anpassas efter panelen eller stacken du använder.',
        'pick_hint' => 'Osäker på vad du ska välja?',
        'pick_auto' => 'Identifiera automatiskt',
        'checklist_title' => 'Checklista för dokumentrot',
        'checklist_sub' => 'Slutför stegen i ordning. Cirka 2–3 minuter.',
        'checklist_note' => 'När du har sparat ändringarna kan det ta några sekunder innan servern tillämpar dem.',
        'status_done' => 'Klart',
        'status_fail' => 'Kräver åtgärd',
        'status_progress' => 'Pågår',
        'status_wait' => 'Väntar',
        'back_hub' => 'Alla servrar',
        'step_n' => 'Steg :n av :total',
        'finish' => 'Slutför och kontrollera webbplatsen',
        'tip_path' => 'Sökvägen måste sluta med public:',
        'php_hint' => '8.2+',
        'shot_login_title' => 'Logga in på :panel',
        'shot_root_title' => 'Ställ in dokumentroten till public',
        'shot_save_title' => 'Spara ändringar',
        'shot_save_d' => 'Klicka på Spara och vänta några sekunder.',
        'shot_check_title' => 'Öppna din webbplats',
        'shot_check_d' => 'Den här installationssidan bör försvinna om dokumentroten är korrekt.',
        'check' => [
            1 => [
                't' => 'Identifiera server',
                'd' => 'Servertyp identifierad',
            ],
            2 => [
                't' => 'Hämta sökväg',
                'd' => 'public-sökvägen är redo att kopieras',
            ],
            3 => [
                't' => 'Öppna hostingpanelen',
                'd' => 'Logga in och öppna webbplatsinställningarna',
            ],
            4 => [
                't' => 'Ändra dokumentrot',
                'd' => 'Peka den mot public-mappen',
            ],
            5 => [
                't' => 'Spara ändringar',
                'd' => 'Klicka på Spara i panelen',
            ],
            6 => [
                't' => 'Verifiera webbplatsen',
                'd' => 'Ladda om och bekräfta att webbplatsen fungerar',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Logga in på panelen',
                    'd' => 'Öppna hostingens kontrollpanel i webbläsaren.',
                ],
                2 => [
                    't' => 'Öppna Domäner / Webbplatser',
                    'd' => 'Hitta avsnittet som listar dina webbplatser eller domäner.',
                ],
                3 => [
                    't' => 'Öppna domänen',
                    'd' => 'Välj domänen och klicka på Hantera / Redigera / Inställningar.',
                ],
                4 => [
                    't' => 'Ändra dokumentrot',
                    'd' => 'Ställ in rotmappen till :path',
                ],
                5 => [
                    't' => 'Spara ändringar',
                    'd' => 'Klicka på Spara och vänta några sekunder.',
                ],
                6 => [
                    't' => 'Kontrollera webbplatsen',
                    'd' => 'Gå tillbaka hit och klicka på ”Kontrollera igen”. Den här sidan ska försvinna.',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'Logga in på cPanel',
                    'd' => 'Öppna cPanel-panelen hos din leverantör.',
                ],
                2 => [
                    't' => 'Gå till Domains',
                    'd' => 'Hitta Domains (eller Addon Domains / Subdomains).',
                ],
                3 => [
                    't' => 'Öppna domänen',
                    'd' => 'Klicka på Manage bredvid din domän i listan.',
                ],
                4 => [
                    't' => 'Ändra Document Root',
                    'd' => 'Ställ in Document Root på :path (måste sluta med public).',
                ],
                5 => [
                    't' => 'Spara',
                    'd' => 'Spara domäninställningarna.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Ladda om webbplatsen. Den här felsidan ska vara borta.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'Logga in på ISPmanager',
                    'd' => 'Öppna ISPmanager i webbläsaren.',
                ],
                2 => [
                    't' => 'WWW → WWW-domains',
                    'd' => 'Öppna listan över webbplatser.',
                ],
                3 => [
                    't' => 'Redigera domänen',
                    'd' => 'Välj domänen och öppna inställningarna.',
                ],
                4 => [
                    't' => 'Hemkatalog',
                    'd' => 'Ställ in webbplatskatalogen på :path',
                ],
                5 => [
                    't' => 'Spara',
                    'd' => 'Spara och tillämpa ändringarna.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Ladda om webbplatsen och bekräfta att den fungerar.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Logga in på Plesk',
                    'd' => 'Öppna Plesk-panelen.',
                ],
                2 => [
                    't' => 'Websites & Domains',
                    'd' => 'Öppna domänlistan.',
                ],
                3 => [
                    't' => 'Hosting Settings',
                    'd' => 'Öppna Hosting Settings för domänen.',
                ],
                4 => [
                    't' => 'Document root',
                    'd' => 'Ställ in Document root på :path',
                ],
                5 => [
                    't' => 'Tillämpa / OK',
                    'd' => 'Spara hostinginställningarna.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Ladda om webbplatsen.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'Logga in på FASTPANEL',
                    'd' => 'Öppna FASTPANEL i webbläsaren.',
                ],
                2 => [
                    't' => 'Sites',
                    'd' => 'Öppna listan över webbplatser.',
                ],
                3 => [
                    't' => 'Webbplatsinställningar',
                    'd' => 'Öppna Settings → Basic för webbplatsen.',
                ],
                4 => [
                    't' => 'Document root',
                    'd' => 'Ställ in ”Document root / Корневая директория” på :path',
                ],
                5 => [
                    't' => 'Spara',
                    'd' => 'Spara webbplatsinställningarna.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Ladda om webbplatsen.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'Logga in på DirectAdmin',
                    'd' => 'Öppna DirectAdmin.',
                ],
                2 => [
                    't' => 'Domain Setup',
                    'd' => 'Öppna Account Manager → Domain Setup.',
                ],
                3 => [
                    't' => 'Välj domän',
                    'd' => 'Öppna domänen du vill åtgärda.',
                ],
                4 => [
                    't' => 'Document Root',
                    'd' => 'Peka Document Root mot :path',
                ],
                5 => [
                    't' => 'Spara',
                    'd' => 'Spara domäninställningar.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Ladda om webbplatsen.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Öppna Apache-konfigurationen',
                    'd' => 'Redigera den virtuella värden (httpd.conf / sites-available).',
                ],
                2 => [
                    't' => 'Hitta DocumentRoot',
                    'd' => 'Leta upp DocumentRoot och Directory för den här webbplatsen.',
                ],
                3 => [
                    't' => 'Ange sökväg till public',
                    'd' => 'DocumentRoot måste vara :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Ange AllowOverride All för den Directory om du använder .htaccess.',
                ],
                5 => [
                    't' => 'Starta om Apache',
                    'd' => 'Starta om eller ladda om Apache.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Ladda om webbplatsen i webbläsaren.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'Öppna nginx-konfigurationen',
                    'd' => 'Redigera serverblocket för den här webbplatsen.',
                ],
                2 => [
                    't' => 'Hitta root',
                    'd' => 'Leta upp root-direktivet.',
                ],
                3 => [
                    't' => 'Ange root till public',
                    'd' => 'root måste vara :path',
                ],
                4 => [
                    't' => 'PHP-plats',
                    'd' => 'Behåll fastcgi SCRIPT_FILENAME som pekar på public index.php.',
                ],
                5 => [
                    't' => 'Ladda om nginx',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Ladda om webbplatsen.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'Öppna IIS Manager',
                    'd' => 'Starta Internet Information Services Manager.',
                ],
                2 => [
                    't' => 'Välj webbplatsen',
                    'd' => 'Välj din webbplats under Sites.',
                ],
                3 => [
                    't' => 'Grundinställningar',
                    'd' => 'Öppna Grundinställningar → Fysisk sökväg.',
                ],
                4 => [
                    't' => 'Ange fysisk sökväg',
                    'd' => 'Peka den mot :path',
                ],
                5 => [
                    't' => 'Tillämpa',
                    'd' => 'Spara och kör iisreset vid behov.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Ladda om webbplatsen.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Öppna Laragon',
                    'd' => 'Öppna Laragons menyprogram i aktivitetsfältet.',
                ],
                2 => [
                    't' => 'Sites / Meny',
                    'd' => 'Öppna Apache/Nginx → sites eller projektmenyn.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Ange Document Root till public-mappen.',
                ],
                4 => [
                    't' => 'Sökväg',
                    'd' => 'Använd :path',
                ],
                5 => [
                    't' => 'Ladda om tjänsterna',
                    'd' => 'Ladda om Apache/Nginx från Laragon.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Öppna webbplatsens URL igen.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'Öppna OpenServer',
                    'd' => 'Öppna kontrollpanelen för Open Server.',
                ],
                2 => [
                    't' => 'Domäner',
                    'd' => 'Öppna domäninställningarna för det här projektet.',
                ],
                3 => [
                    't' => 'Rotmapp',
                    'd' => 'Ange webbplatsens rotmapp.',
                ],
                4 => [
                    't' => 'Använd public',
                    'd' => 'Root måste vara :path',
                ],
                5 => [
                    't' => 'Spara och starta om',
                    'd' => 'Spara och starta om servermodulerna.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Ladda om webbplatsen.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'Öppna XAMPP-konfigurationen',
                    'd' => 'Redigera httpd-vhosts.conf (eller använd ett vhost-gränssnitt).',
                ],
                2 => [
                    't' => 'Hitta vhosten',
                    'd' => 'Hitta VirtualHost för den här webbplatsen.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'Ange DocumentRoot till :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All i Directory.',
                ],
                5 => [
                    't' => 'Starta om Apache',
                    'd' => 'Starta om Apache från XAMPP-kontrollpanelen.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Ladda om webbplatsen.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'Öppna compose-/image-konfigurationen',
                    'd' => 'Hitta var webbserverns dokumentrot är angiven.',
                ],
                2 => [
                    't' => 'Peka mot public',
                    'd' => 'Montera eller ange roten till public-katalogen.',
                ],
                3 => [
                    't' => 'Sökväg',
                    'd' => 'I containern är detta vanligtvis /var/www/html/public eller :path',
                ],
                4 => [
                    't' => 'Bygg om / återskapa',
                    'd' => 'Återskapa containern så att ändringen träder i kraft.',
                ],
                5 => [
                    't' => 'Kontrollera loggar',
                    'd' => 'Se till att nginx/apache startar utan fel.',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Öppna webbplatsens URL.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Öppna en terminal',
                    'd' => 'cd till projektmappen (där denna index.php ligger).',
                ],
                2 => [
                    't' => 'Kör med -t public',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'Servera inte projektroten',
                    'd' => 'Utan -t public visas den här felsidan.',
                ],
                4 => [
                    't' => 'Valfri router',
                    'd' => 'Vid behov: php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'Öppna URL:en',
                    'd' => 'Besök http://127.0.0.1:8080',
                ],
                6 => [
                    't' => 'Verifiera',
                    'd' => 'Den här installationssidan bör inte visas.',
                ],
            ],
        ],
    ],
];
