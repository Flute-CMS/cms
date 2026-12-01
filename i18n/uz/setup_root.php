<?php

return [
    'meta' => [
        'title' => 'Sayt notoʻgʻri papkadan ochilmoqda',
        'html_lang' => 'uz',
    ],
    'lang' => [
        'label' => 'Til',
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
        'exists' => ':label allaqachon mavjud va oʻzgartirilmadi.',
        'no_dir' => 'Papka topilmadi: :dir',
        'not_writable' => 'Yozish ruxsati yoʻq: :dir',
        'write_failed' => ':label yozib boʻlmadi',
        'created' => ':label yaratildi',
        'runtime_partial' => 'Baʼzi papkalarda xatolik: :list',
        'runtime_detail' => 'yaratildi: :created, tuzatildi: :fixed',
        'runtime_ok_skip' => 'Barcha ish papkalari allaqachon mavjud va yozish mumkin',
        'runtime_created' => 'yaratildi: :list',
        'runtime_perms' => 'ruxsatlar: :list',
        'no_fixes' => 'Hech qanday amal tanlanmagan.',
        'unknown_fix' => 'Nomaʼlum tuzatish: :id',
        'not_implemented' => 'Amalga oshirilmagan',
        'skip_suffix' => ' (oʻtkazib yuborildi)',
        'ok_suffix' => ':id: ok',
        'skip_id' => ':id: oʻtkazib yuborildi',
        'err_id' => ':id: xatolik',
    ],
    'ui' => [
        'h1' => 'Sayt notoʻgʻri papkadan ochilmoqda',
        'lead' => 'Veb-server loyihaning ildiz papkasini taqdim etmoqda. U public papkasini taqdim etishi kerak.',
        'root_label' => 'Sayt ildizi',
        'now' => 'Server endi taqdim etadi',
        'copy' => 'Nusxalash',
        'check_root_w' => 'loyiha ildizi yozish mumkin',
        'check_public_w' => 'public/ yozish mumkin',
        'check_htaccess' => '.htaccess public/ ga yoʻnaltiradi',
        'universal_btn' => 'Saytni shu yerdan ishga tushirish',
        'universal_d' => 'Sayt darhol ishga tushadi, server sozlamalarini oʻzgartirish shart emas. Yopiq papkalar yopiq qoladi. Keyinchalik public ni sayt ildizi qilib belgilash baribir yaxshiroq variant. Bu sahifa ?flute_setup=1 da qoladi.',
        'universal_unsafe' => 'Bu server storage papkasidagi fayllarni soʻragan har kimga beradi. Agar sayt shu yerdan ishlasa, jurnallar va zaxira nusxalarni yuklab olish mumkin. Sayt ildizi sifatida public papkasini belgilang.',
        'bridge_done' => 'Tayyor. Sayt ochilmoqda…',
        'bridge_no_app' => 'Ilova oʻrnatilmagan: vendor yoki public/index.php yoʻq. Avval composer install ni ishga tushiring.',
        'fix_btn' => 'Avtomatik tuzatish',
        'fix_d' => 'Flute yetishmayotgan fayllarni loyiha papkasida yaratadi. Mavjud fayllar ustidan yozilmaydi.',
        'restart_d' => 'Serverni Ctrl+C bilan toʻxtatib, uni public papkasi bilan qayta ishga tushiring.',
        'check_again' => 'Qayta tekshirish',
        'tools_title' => 'Yordamchi fayllarni yaratish',
        'tools_sub' => 'Fayllar loyiha papkasiga joylanadi. Mavjud fayllar ustidan yozilmaydi, server sozlamalari oʻzgartirilmaydi.',
        'tools_none' => 'Yaratadigan narsa yoʻq: fayllar allaqachon mavjud yoki papkaga yozish mumkin emas.',
        'apply_selected' => 'Tanlanganlarni yaratish',
        'already' => 'allaqachon mavjud',
        'no_perms' => 'yozish ruxsati yoʻq',
        'select_one' => 'Kamida bitta faylni tanlang.',
        'applying' => 'Ishlanmoqda…',
        'reloading' => 'Qayta yuklanmoqda…',
        'request_fail' => 'So‘rov bajarilmadi. Qayta urinib ko‘ring.',
        'done' => 'Bajarildi.',
        'error' => 'Nimadir xato ketdi.',
        'warn_htaccess' => 'Loyiha ildizidagi .htaccess allaqachon public papkasiga yo‘naltiradi, lekin server uni e’tiborsiz qoldiradi. mod_rewrite va AllowOverride All ni yoqing yoki public ni sayt ildizi qilib belgilang.',
        'warn_ext' => 'PHP kengaytmalari yetishmayapti: :list. Ularni hosting panelida yoki php.ini da yoqing.',
        'guide_over' => 'Sayt ildizini qanday o‘zgartirish mumkin',
        'guide_change' => 'Boshqa server',
        'guide_pick' => 'Serverni tanlang',
        'guide_general' => 'Istalgan server',
        'g_open' => 'Panelda sayt sozlamalarini oching',
        'g_field' => 'Ushbu yo‘lni :field maydoniga kiriting',
        'g_save' => 'Saqlang va “Qayta tekshirish” tugmasini bosing',
        'g_file' => 'Server sozlamalarini oching',
        'g_code' => 'public papkasini ildiz qilib belgilang',
        'g_restart' => 'Serverni qayta ishga tushiring',
        'g_cli_stop' => 'Serverni Ctrl+C bilan to‘xtating',
        'g_cli_run' => 'Uni public papkasi bilan ishga tushiring',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => 'Loyiha ildizidagi .htaccess',
            'desc' => 'Apache va LiteSpeed uchun: so‘rovlarni public ga yo‘naltiradi',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'IIS uchun: so‘rovlarni public ga yo‘naltiradi',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'public ichidagi manzil qoidalari',
        ],
        'runtime_dirs' => [
            'label' => 'Ishchi papkalar',
            'desc' => 'storage va public/uploads, yozish huquqi bilan',
        ],
        'nginx_snippet' => [
            'label' => 'Nginx sozlamalari namunasi',
            'desc' => 'flute.nginx.conf.example fayli. U o‘z-o‘zidan qo‘llanilmaydi',
        ],
        'caddy_snippet' => [
            'label' => 'Caddyfile namunasi',
            'desc' => 'flute.Caddyfile.example fayli. U o‘z-o‘zidan qo‘llanilmaydi',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'public papkasini belgilash imkoni bo‘lmaganda php -S uchun',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'Eng ko‘p tarqalgan; .htaccess ni qo‘llab-quvvatlaydi',
            'restart' => 'Apache ni :stack panelidan qayta ishga tushiring',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf yoki sites-available',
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
            'label' => 'PHP ichki serveri',
            'desc' => 'Mahalliy ishlab chiqish uchun php -S',
            'file' => 'Ishga tushirish buyrug‘i (loyiha ildizidagi terminal)',
            'restart' => 'Serverni to‘xtating (Ctrl+C) va -t public bilan qayta ishga tushiring',
        ],
        'unknown' => [
            'label' => 'Boshqa',
            'desc' => 'Noma’lum yoki ro‘yxatda yo‘q',
            'file' => 'Veb-server sozlamalaringiz (virtual host)',
            'code' => 'Virtual host ildizini quyidagiga o‘rnating:
:path',
            'restart' => 'Sozlamalarni saqlagandan so‘ng veb-serverni qayta ishga tushiring',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker: compose faylida veb-serverni /public ga yo\'naltiring va konteynerni qayta yig\'ing.',
        'openserver' => 'Open Server: domen → ildiz papka → …/public ni belgilang (CMS ildizi emas).',
        'laragon' => 'Laragon: Menu → Apache/Nginx → sites → Document Root → …/public',
        'xampp' => 'XAMPP: httpd-vhosts.conf → DocumentRoot ni …/public ga + AllowOverride All',
        'wamp' => 'Wamp: Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP: Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Laravel kabi: veb-server faqat public papkani ko\'rsatishi kerak, loyiha ildizini emas.',
            1 => 'Panelda odatda faqat document root ni o\'zgartirish kifoya; nginx/apache ni qo\'lda tahrirlash kamdan-kam kerak bo\'ladi.',
            2 => 'Ildizni o\'zgartirgach, saytni saqlang. Panel server sozlamalarini o\'zi qayta yig\'adi.',
        ],
        'php_value' => ':php+ (mavjud bo\'lsa 8.3 afzal)',
        'generic_name' => 'Hosting paneli',
        'generic_hint' => 'Sayt panelida Document Root / ildiz katalogini :path ga o\'zgartiring',
        'generic_crumbs' => [
            0 => 'Saytlar',
            1 => 'sizning domeningiz',
            2 => 'Sozlamalar',
        ],
        'generic_root' => 'Document Root (ildiz katalog)',
        'generic_php' => 'PHP versiyasi',
        'generic_ext' => 'PHP kengaytmalari',
        'generic_notes' => [
            0 => 'Document Root, Website directory, Running directory, Public path kabi maydonni qidiring.',
            1 => 'Qiymat /public bilan tugashi kerak.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL: sites → sayt → Settings → Site directory → Subdirectory → public',
            'crumbs' => [
                0 => 'Saytlar',
                1 => 'sizning domeningiz',
                2 => 'Sozlamalar',
                3 => 'Site directory',
            ],
            'root_label' => 'Subdirectory',
            'php_label' => 'PHP → sayt uchun versiya',
            'ext_label' => 'PHP → kengaytmalar',
            'notes' => [
                0 => 'Site → Settings → “Site directory” yorlig\'i: “Subdirectory” ni public ga o\'rnating.',
                1 => 'Site → Settings → “Backend (PHP, Reverse proxy, etc.)” yorlig\'i: PHP-FPM handler va versiya ≥ :php.',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk: Websites & Domains → domen → Hosting Settings → Document root → :path',
            'crumbs' => [
                0 => 'Websites & Domains',
                1 => 'domen',
                2 => 'Hosting & DNS',
                3 => 'Hosting Settings',
            ],
            'root_label' => 'Document root',
            'php_label' => 'PHP versiyasi',
            'ext_label' => 'PHP sozlamalari / kengaytmalari',
            'notes' => [
                0 => 'Hosting Settings → Document root: public papkani tanlang (yoki …/public ni kiriting).',
                1 => 'PHP: “FPM application served by nginx” (yoki Apache+FPM) va versiya ≥ :php.',
                2 => 'open_basedir ni storage/ va vendor/ ni kesib tashlaydigan darajada tor qilib qo\'ymang.',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel: Domains → domen → Document Root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'sizning domeningiz / subdomeningiz',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Select PHP Version (MultiPHP / CloudLinux Selector)',
            'ext_label' => 'Select PHP Version dagi kengaytmalar',
            'notes' => [
                0 => 'Domains → Document Root yonidagi qalamcha → …/public ni o\'rnating (public_html dagi CMS ildizi emas).',
                1 => 'Agar asosiy domen ildizni o\'zgartira olmasa, CMS ni public_html dan yuqoriga joylashtiring va public_html = public qilib bog\'lang, yoki Document Root = …/public bo\'lgan subdomendan foydalaning.',
                2 => 'Select PHP Version → Extensions: kerakli modullarni yoqing; eski PHP 7 dan saqlaning.',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin: Domain Setup → Document Root → :path',
            'crumbs' => [
                0 => 'Account Manager',
                1 => 'Domain Setup',
                2 => 'domen',
            ],
            'root_label' => 'Document Root / public_html yo\'li',
            'php_label' => 'PHP Version Selector',
            'ext_label' => 'PHP kengaytmalari (CustomBuild / PHP Settings)',
            'notes' => [
                0 => 'Document Root allaqachon …/public da bo\'lgan domen/subdomen yaratish afzal.',
                1 => 'PHP Settings da PHP-FPM + versiya ≥ :php.',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager: WWW → WWW-domenlar → Katalog → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'WWW-domenlar',
                2 => 'domen',
                3 => 'Tahrirlash',
            ],
            'root_label' => 'Uy katalogi / Katalog',
            'php_label' => 'PHP versiyasi / rejimi (PHP-FPM)',
            'ext_label' => 'PHP sozlamalari → modullar',
            'notes' => [
                0 => 'ISPmanager uchun Laravel qo\'llanmalaridagi kabi: sayt katalogi = public, PHP rejimi = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'Domen yaratishda darhol …/public ni uy katalogi sifatida belgilang.',
                2 => 'Composer/CLI kerak bo\'lsa, loyiha ildizidan (public dan bir daraja yuqori) ishga tushiring.',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP: Web → Tahrirlash → Maxsus hujjat ildizi → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domen',
                2 => 'Tahrirlash',
            ],
            'root_label' => 'Maxsus hujjat ildizi / Hujjat ildizi',
            'php_label' => 'Backend shabloni / PHP versiyasi',
            'ext_label' => 'PHP modullari',
            'notes' => [
                0 => 'Domenni tahrirlang → Maxsus hujjat ildizini yoqing → Katalog = public (yoki to\'liq yo\'l …/public).',
                1 => 'Backend: PHP-FPM ≥ :php.',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP: Web → Domenni tahrirlash → Hujjat ildizi → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domen',
                2 => 'Tahrirlash',
            ],
            'root_label' => 'Hujjat ildizi',
            'php_label' => 'PHP versiyasi / shabloni',
            'ext_label' => 'PHP modullari',
            'notes' => [
                0 => 'Hujjat ildizini …/public ga o\'rnating va saqlang. Server sozlamalari o\'z-o\'zidan yangilanadi.',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel: Veb-sayt → Sozlamalar → Ish katalogi / sayt katalogi → public',
            'crumbs' => [
                0 => 'Veb-sayt',
                1 => 'Sozlamalar',
                2 => 'Sayt katalogi',
            ],
            'root_label' => 'Veb-sayt katalogi + Ish katalogi',
            'php_label' => 'PHP versiyasi',
            'ext_label' => 'App Store / PHP kengaytmalari',
            'notes' => [
                0 => 'Veb-sayt katalogi = CMS ildizi; Ish katalogi = /public (aaPanel dagi odatiy Laravel uslubi).',
                1 => 'Yoki Veb-sayt katalogini to\'g\'ridan-to\'g\'ri …/public ga o\'rnating.',
                2 => 'Dastur do\'koni → PHP → Kengaytmalarni o\'rnatish: intl, fileinfo, pdo, zip, gmp, bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel: Veb-saytlar → Boshqarish → Ildizni o\'zgartirish → :path',
            'crumbs' => [
                0 => 'Veb-saytlar',
                1 => 'Veb-saytlar ro\'yxati',
                2 => 'Boshqarish',
                3 => 'Qayta yozish / Yo\'l',
            ],
            'root_label' => 'Hujjat ildizi',
            'php_label' => 'PHP versiyasi (PHP ni tanlash)',
            'ext_label' => 'PHP kengaytmalari (LiteSpeed / lsphp)',
            'notes' => [
                0 => 'Boshqarish → Hujjat ildizini …/public ga o\'zgartiring.',
                1 => 'PHP ni tanlang → lsphp ≥ :php.',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel: Saytlar → Ildiz katalogi → :path',
            'crumbs' => [
                0 => 'Saytlar',
                1 => 'sayt',
                2 => 'Sozlamalar',
            ],
            'root_label' => 'Ildiz katalogi',
            'php_label' => 'PHP versiyasi',
            'ext_label' => 'PHP kengaytmalari',
            'notes' => [
                0 => 'Ildiz katalogi = …/public (CloudPanel vhost ni o\'zi yaratadi).',
                1 => 'Sayt sozlamalarida kerakli kengaytmalar bilan PHP versiyasi ≥ :php.',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig: Saytlar → Veb-sayt → Hujjat ildizi → :path',
            'crumbs' => [
                0 => 'Saytlar',
                1 => 'Veb-sayt',
                2 => 'Parametrlar / Asosiy',
            ],
            'root_label' => 'Hujjatlar ildizi',
            'php_label' => 'PHP versiyasi / PHP-FPM',
            'ext_label' => 'PHP sozlamalari',
            'notes' => [
                0 => 'Hujjatlar ildizi → …/public, PHP-FPM yoqilgan. Tahrirlash uchun konfiguratsiya yo\'q.',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP: Domains → Document Root → :path',
            'crumbs' => [
                0 => 'Domenlar',
                1 => 'Domenlar ro\'yxati',
                2 => 'Tahrirlash',
            ],
            'root_label' => 'Hujjatlar ildizi',
            'php_label' => 'PHP tanlagichi',
            'ext_label' => 'PHP modullari',
            'notes' => [
                0 => 'Hujjatlar ildizi → …/public, PHP tanlagichi ≥ :php.',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin: Configure Website → Document Root → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'Xizmatlar',
                2 => 'Saytni sozlash',
            ],
            'root_label' => 'Hujjatlar ildizi',
            'php_label' => 'PHP versiyasi / Ish rejimi',
            'ext_label' => 'PHP konfiguratsiyasi',
            'notes' => [
                0 => 'Saytni sozlash → Hujjatlar ildizi = …/public; PHP-FPM rejimi.',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud: Web Application → Public Path → public',
            'crumbs' => [
                0 => 'Veb-ilovalar',
                1 => 'ilova',
                2 => 'Sozlamalar',
            ],
            'root_label' => 'Ommaviy yo\'l',
            'php_label' => 'PHP versiyasi',
            'ext_label' => 'PHP kengaytmalari',
            'notes' => [
                0 => 'RunCloud\'dagi Laravel kabi: ilova ildizi = CMS ildizi, Ommaviy yo\'l = public.',
                1 => 'Hujjatlar ildizini Ommaviy yo\'lsiz repo ildizida qoldirmang.',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot: Apps → public folder → public',
            'crumbs' => [
                0 => 'Ilovalar',
                1 => 'ilova',
                2 => 'Sozlamalar',
            ],
            'root_label' => 'Ilova ildizi / ommaviy papka',
            'php_label' => 'PHP versiyasi',
            'ext_label' => 'PHP kengaytmalari',
            'notes' => [
                0 => 'Ommaviy papka = public (Laravel uslubidagi ilovalar uchun standart).',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor: Domains → Document root → :path',
            'crumbs' => [
                0 => 'Domenlar',
                1 => 'domen',
                2 => 'Sozlamalar',
            ],
            'root_label' => 'Hujjatlar ildizi',
            'php_label' => 'PHP konfiguratsiyasi',
            'ext_label' => 'PHP kengaytmalari',
            'notes' => [
                0 => 'Hujjatlar ildizi = …/public.',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP: WWW → Document root → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'domen',
                2 => 'Sozlamalar',
            ],
            'root_label' => 'Hujjatlar ildizi',
            'php_label' => 'PHP versiyasi',
            'ext_label' => 'PHP modullari',
            'notes' => [
                0 => 'Hujjatlar ildizi = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Yordam',
        'nav_check' => 'Serverni tekshirish',
        'nav_diag' => 'Diagnostika',
        'nav_docs' => 'Hujjatlar',
        'nav_community' => 'Hamjamiyat',
        'nav_support' => 'Qo\'llab-quvvatlashga murojaat qilish',
        'help_title' => 'Yordam kerakmi?',
        'help_text' => 'Agar bu qo\'llanma yordam bermagan bo\'lsa, qo\'llab-quvvatlash xizmatiga murojaat qiling.',
        'help_btn' => 'Qo\'llab-quvvatlashga murojaat qilish',
        'crumb_docs' => 'Hujjatlar',
        'crumb_root' => 'Hujjatlar ildizi',
        'tag_shared' => 'Umumiy hosting',
        'tag_vhost' => 'Virtual host',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Lokal ishlab chiqish',
        'tag_container' => 'Konteyner',
        'qa_title' => 'Tezkor amallar',
        'qa_fix' => 'Avtomatik tuzatish',
        'qa_fix_d' => 'Flute loyihada yordamchi fayllarni yaratishga harakat qiladi',
        'qa_guide' => 'Bosqichma-bosqich qo\'llanma',
        'qa_guide_d' => 'Skrinshotlar bilan batafsil qadamlar',
        'qa_copy' => 'Xabarni nusxalash',
        'qa_copy_d' => 'Hosting qo\'llab-quvvatlashi / texnik jamoa uchun',
        'pick_title' => 'Server turini tanlang',
        'pick_sub' => 'Qo\'llanma siz ishlatadigan panel yoki stekka mos keladi.',
        'pick_hint' => 'Nimani tanlashni bilmayapsizmi?',
        'pick_auto' => 'Avtomatik aniqlash',
        'checklist_title' => 'Hujjatlar ildizi tekshiruv ro\'yxati',
        'checklist_sub' => 'Qadamlarni tartib bilan bajaring. Taxminan 2–3 daqiqa.',
        'checklist_note' => 'O\'zgarishlarni saqlagandan so\'ng, server ularni qo\'llashi uchun bir necha soniya kerak bo\'lishi mumkin.',
        'status_done' => 'Bajarildi',
        'status_fail' => 'E\'tibor talab qiladi',
        'status_progress' => 'Jarayonda',
        'status_wait' => 'Kutilmoqda',
        'back_hub' => 'Barcha serverlar',
        'step_n' => 'Qadam :n / :total',
        'finish' => 'Tugatish va saytni tekshirish',
        'tip_path' => 'Yo\'l public bilan tugashi kerak:',
        'php_hint' => '8.2+',
        'shot_login_title' => ':panel ga kirish',
        'shot_root_title' => 'Hujjatlar ildizini public ga o\'rnating',
        'shot_save_title' => 'O\'zgarishlarni saqlash',
        'shot_save_d' => 'Saqlash tugmasini bosing va bir necha soniya kuting.',
        'shot_check_title' => 'Saytingizni oching',
        'shot_check_d' => 'Agar Hujjatlar ildizi to\'g\'ri bo\'lsa, bu sozlash sahifasi yo\'qolishi kerak.',
        'check' => [
            1 => [
                't' => 'Serverni aniqlash',
                'd' => 'Server turi aniqlandi',
            ],
            2 => [
                't' => 'Yo\'lni olish',
                'd' => 'public yo\'li nusxalashga tayyor',
            ],
            3 => [
                't' => 'Hosting panelini ochish',
                'd' => 'Tizimga kiring va sayt sozlamalarini oching',
            ],
            4 => [
                't' => 'Hujjatlar ildizini o\'zgartirish',
                'd' => 'Uni public jildiga yo\'naltiring',
            ],
            5 => [
                't' => 'O\'zgarishlarni saqlash',
                'd' => 'Panelda Saqlash tugmasini bosing',
            ],
            6 => [
                't' => 'Saytni tekshirish',
                'd' => 'Sahifani yangilang va sayt ishlayotganiga ishonch hosil qiling',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Panelga kirish',
                    'd' => 'Hosting boshqaruv panelini brauzerda oching.',
                ],
                2 => [
                    't' => 'Domenlar / Saytlar bo\'limini oching',
                    'd' => 'Saytlaringiz yoki domenlaringiz ro\'yxati keltirilgan bo\'limni toping.',
                ],
                3 => [
                    't' => 'Domenni oching',
                    'd' => 'Domenni tanlang va Boshqarish / Tahrirlash / Sozlamalar tugmasini bosing.',
                ],
                4 => [
                    't' => 'Hujjatlar ildizini o\'zgartirish',
                    'd' => 'Ildiz jildini :path ga o\'rnating',
                ],
                5 => [
                    't' => 'O\'zgarishlarni saqlash',
                    'd' => 'Saqlash tugmasini bosing va bir necha soniya kuting.',
                ],
                6 => [
                    't' => 'Saytni tekshiring',
                    'd' => 'Bu yerga qaytib, “Yana tekshirish” tugmasini bosing. Bu sahifa yo‘qolishi kerak.',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'cPanel’ga kiring',
                    'd' => 'Xostingingizdan cPanel boshqaruv panelini oching.',
                ],
                2 => [
                    't' => 'Domenlar bo‘limiga o‘ting',
                    'd' => 'Domenlar (yoki Qo‘shimcha domenlar / Subdomenlar) bo‘limini toping.',
                ],
                3 => [
                    't' => 'Domenni oching',
                    'd' => 'Ro‘yxatda domeningiz yonidagi Boshqarish tugmasini bosing.',
                ],
                4 => [
                    't' => 'Hujjat ildizini o‘zgartiring',
                    'd' => 'Hujjat ildizini :path ga o‘rnating (public bilan tugashi shart).',
                ],
                5 => [
                    't' => 'Saqlash',
                    'd' => 'Domen sozlamalarini saqlang.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Saytni qayta yuklang. Bu xato sahifasi yo‘qolishi kerak.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'ISPmanager’ga kiring',
                    'd' => 'Brauzerda ISPmanager’ni oching.',
                ],
                2 => [
                    't' => 'WWW → WWW-domenlar',
                    'd' => 'Saytlar ro‘yxatini oching.',
                ],
                3 => [
                    't' => 'Domenni tahrirlang',
                    'd' => 'Domenni tanlab, sozlamalarni oching.',
                ],
                4 => [
                    't' => 'Uy katalogi',
                    'd' => 'Sayt katalogini :path ga o‘rnating',
                ],
                5 => [
                    't' => 'Saqlash',
                    'd' => 'Saqlang va o‘zgarishlarni qo‘llang.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Saytni qayta yuklab, ishlayotganiga ishonch hosil qiling.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Plesk’ga kiring',
                    'd' => 'Plesk panelini oching.',
                ],
                2 => [
                    't' => 'Saytlar va domenlar',
                    'd' => 'Domenlar ro‘yxatini oching.',
                ],
                3 => [
                    't' => 'Xosting sozlamalari',
                    'd' => 'Domen uchun xosting sozlamalarini oching.',
                ],
                4 => [
                    't' => 'Hujjat ildizi',
                    'd' => 'Hujjat ildizini :path ga o‘rnating',
                ],
                5 => [
                    't' => 'Qo‘llash / OK',
                    'd' => 'Xosting sozlamalarini saqlang.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Saytni qayta yuklang.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'FASTPANEL’ga kiring',
                    'd' => 'Brauzerda FASTPANEL’ni oching.',
                ],
                2 => [
                    't' => 'Saytlar',
                    'd' => 'Saytlar ro‘yxatini oching.',
                ],
                3 => [
                    't' => 'Sayt sozlamalari',
                    'd' => 'Sayt uchun Sozlamalar → Asosiy bo‘limini oching.',
                ],
                4 => [
                    't' => 'Hujjat ildizi',
                    'd' => '“Hujjat ildizi / Корневая директория” ni :path ga o‘rnating',
                ],
                5 => [
                    't' => 'Saqlash',
                    'd' => 'Sayt sozlamalarini saqlang.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Saytni qayta yuklang.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'DirectAdmin’ga kiring',
                    'd' => 'DirectAdmin’ni oching.',
                ],
                2 => [
                    't' => 'Domen sozlamalari',
                    'd' => 'Hisob boshqaruvi → Domen sozlamalari bo‘limini oching.',
                ],
                3 => [
                    't' => 'Domenni tanlang',
                    'd' => 'Tuzatmoqchi bo‘lgan domenni oching.',
                ],
                4 => [
                    't' => 'Hujjat ildizi',
                    'd' => 'Hujjat ildizini :path ga yo‘naltiring',
                ],
                5 => [
                    't' => 'Saqlash',
                    'd' => 'Domen sozlamalarini saqlang.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Saytni qayta yuklang.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Apache konfiguratsiyasini ochish',
                    'd' => 'Virtual hostni tahrirlang (httpd.conf / sites-available).',
                ],
                2 => [
                    't' => 'DocumentRoot ni toping',
                    'd' => 'Ushbu sayt uchun DocumentRoot va Directory ni toping.',
                ],
                3 => [
                    't' => 'Yo\'lni public ga o\'rnating',
                    'd' => 'DocumentRoot :path bo\'lishi kerak',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Agar .htaccess dan foydalansangiz, ushbu Directory uchun AllowOverride All ni o\'rnating.',
                ],
                5 => [
                    't' => 'Apache ni qayta ishga tushirish',
                    'd' => 'Apache ni qayta ishga tushiring yoki qayta yuklang.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Saytni brauzerda qayta yuklang.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'nginx konfiguratsiyasini ochish',
                    'd' => 'Ushbu sayt uchun server blokini tahrirlang.',
                ],
                2 => [
                    't' => 'root ni toping',
                    'd' => 'root direktivasini toping.',
                ],
                3 => [
                    't' => 'root ni public ga o\'rnating',
                    'd' => 'root :path bo\'lishi kerak',
                ],
                4 => [
                    't' => 'PHP joylashuvi',
                    'd' => 'fastcgi SCRIPT_FILENAME public index.php ga ishora qilishini saqlang.',
                ],
                5 => [
                    't' => 'nginx ni qayta yuklash',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Saytni qayta yuklang.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'IIS Manager ni ochish',
                    'd' => 'Internet Information Services Manager ni ishga tushiring.',
                ],
                2 => [
                    't' => 'Saytni tanlang',
                    'd' => 'Sites ostidan veb-saytingizni tanlang.',
                ],
                3 => [
                    't' => 'Asosiy sozlamalar',
                    'd' => 'Basic Settings → Physical path ni oching.',
                ],
                4 => [
                    't' => 'Jismoniy yo\'lni o\'rnating',
                    'd' => 'Uni :path ga yo\'naltiring',
                ],
                5 => [
                    't' => 'Qo\'llash',
                    'd' => 'Saqlang va kerak bo\'lsa iisreset ni ishga tushiring.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Saytni qayta yuklang.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Laragon ni ochish',
                    'd' => 'Laragon menyu trey ilovasini oching.',
                ],
                2 => [
                    't' => 'Sites / Menyu',
                    'd' => 'Apache/Nginx → sites yoki loyiha menyusini oching.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Document Root ni public jildiga o\'rnating.',
                ],
                4 => [
                    't' => 'Yo\'l',
                    'd' => ':path dan foydalaning',
                ],
                5 => [
                    't' => 'Xizmatlarni qayta yuklash',
                    'd' => 'Laragon dan Apache/Nginx ni qayta yuklang.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Sayt URL manzilini qayta oching.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'OpenServer ni ochish',
                    'd' => 'Open Server boshqaruv panelini oching.',
                ],
                2 => [
                    't' => 'Domenlar',
                    'd' => 'Ushbu loyiha uchun domen sozlamalarini oching.',
                ],
                3 => [
                    't' => 'Ildiz jildi',
                    'd' => 'Saytning ildiz jildini o\'rnating.',
                ],
                4 => [
                    't' => 'public dan foydalaning',
                    'd' => 'Ildiz :path bo\'lishi kerak',
                ],
                5 => [
                    't' => 'Saqlash va qayta ishga tushirish',
                    'd' => 'Server modullarini saqlang va qayta ishga tushiring.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Saytni qayta yuklang.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'XAMPP konfiguratsiyasini oching',
                    'd' => 'httpd-vhosts.conf faylini tahrirlang (yoki vhost interfeysidan foydalaning).',
                ],
                2 => [
                    't' => 'Vhostni toping',
                    'd' => 'Ushbu sayt uchun VirtualHost yozuvini toping.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'DocumentRoot ni :path ga o\'rnating',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Directory ichida AllowOverride All qo\'ying.',
                ],
                5 => [
                    't' => 'Apache ni qayta ishga tushiring',
                    'd' => 'Apache ni XAMPP boshqaruv panelidan qayta ishga tushiring.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Saytni qayta yuklang.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'compose / image konfiguratsiyasini oching',
                    'd' => 'Veb-server document root qayerda belgilanganini toping.',
                ],
                2 => [
                    't' => 'public ga yo\'naltiring',
                    'd' => 'Root ni public katalogiga ulang yoki o\'rnating.',
                ],
                3 => [
                    't' => 'Yo\'l',
                    'd' => 'Konteyner ichida bu odatda /var/www/html/public yoki :path bo\'ladi',
                ],
                4 => [
                    't' => 'Qayta qurish / qayta yaratish',
                    'd' => 'O\'zgarish kuchga kirishi uchun konteynerni qayta yarating.',
                ],
                5 => [
                    't' => 'Loglarni tekshiring',
                    'd' => 'nginx/apache xatosiz ishga tushishiga ishonch hosil qiling.',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Sayt URL manzilini oching.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Terminalni oching',
                    'd' => 'Loyiha papkasiga o\'ting (bu index.php joylashgan joyga).',
                ],
                2 => [
                    't' => '-t public bilan ishga tushiring',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'Loyiha ildizini xizmat qilmang',
                    'd' => '-t public bo\'lmasa, ushbu xato sahifasini ko\'rasiz.',
                ],
                4 => [
                    't' => 'Ixtiyoriy router',
                    'd' => 'Agar kerak bo\'lsa: php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'URL manzilni oching',
                    'd' => 'http://127.0.0.1:8080 manziliga tashrif buyuring',
                ],
                6 => [
                    't' => 'Tekshirish',
                    'd' => 'Ushbu sozlash sahifasi ko\'rinmasligi kerak.',
                ],
            ],
        ],
    ],
];
