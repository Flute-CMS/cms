<?php

return [
    'locked' => 'Sayt allaqachon oʻrnatilgan, lekin sozlamalari ustiga yozib yuborilgan. config papkasini zaxira nusxadan tiklang. Saytni qaytadan oʻrnatish uchun storage/.installed faylini oʻchiring.',
    'title' => 'Flute oʻrnatish',
    'error_back' => 'Sozlashga qaytish',
    'requirements' => [
        'installed' => 'oʻrnatilgan',
        'not_installed' => 'oʻrnatilmagan',
        'writable' => 'yozish mumkin',
        'not_writable' => 'yozib boʻlmaydi',
    ],
    'common' => [
        'next' => 'Davom etish',
        'back' => 'Orqaga',
        'change' => 'Oʻzgartirish',
        'copy' => 'Nusxalash',
        'language' => 'Oʻrnatish tili',
        'checking' => 'Tekshirilmoqda',
        'lost' => 'Server javob bermadi. Internet aloqasini tekshirib, qayta urinib koʻring.',
        'skip' => 'Oʻtkazib yuborish',
    ],
    'lang' => [
        'title' => 'Tilni tanlang',
    ],
    'host' => [
        'title' => 'Sayt qayerda joylashgan',
        'lead' => 'Aynan sizning panelingizda qayerni bosish kerakligini koʻrsatamiz.',
        'detected' => 'Sizda :panel boʻlsa kerak. Agar unday boʻlmasa, oʻzingiznikini tanlang.',
        'own_hint' => 'panelsiz, SSH orqali kirish',
        'unsure' => 'Ishonchingiz komil emasmi? Panel havolasi hostingdan kelgan xatda bor.',
        'label' => 'Hosting',
    ],
    'check' => [
        'extensions' => 'Kengaytmalar: :passed / :total',
        'folders' => 'Fayllar uchun papkalar',
        'title' => 'Serverni sozlash kerak',
        'lead' => ':total ta tekshiruvdan :passed tasi oʻtdi. Qolganlarisiz sayt ishga tushmaydi.',
        'again' => 'Qayta tekshirish',
        'still' => 'Hali tuzatilmagan. Sozlamalarni hozirgina oʻzgartirgan boʻlsangiz, bir daqiqa kuting: hosting ularni biroz kechikib qoʻllaydi.',
        'guide' => 'PHP kengaytmasini qanday yoqish mumkin',
        'advice_title' => 'Server tayyor, uni yanada tezlashtirish mumkin',
        'advice_lead' => 'Bularning hech biri oʻrnatishga toʻsqinlik qilmaydi. Hosting paneli ochiq turganda qoʻlingizdan kelganini tuzating yoki davom eting.',
        'advice_more' => 'Buni ham tuzatgan maʼqul — oʻrnatish bunga bogʻliq emas:',
        'advice_later' => 'Oʻrnatishdan soʻng admin panel jonli saytda siqish va keshlashni ham tekshiradi va bu roʻyxatni “Tizim haqida” boʻlimida saqlaydi.',
        'speed_guide' => 'Saytni qayerda tezlashtirish mumkin',
        'ext' => [
            'title' => 'PHP kengaytmasi “:name” yoqilmagan',
            'text' => 'U hostingning PHP sozlamalarida yoqiladi.',
        ],
        'php' => [
            'title' => 'PHP :name yoki undan yangisi kerak',
            'text' => 'Sayt hozir PHP :current da ishlayapti. Versiya hostingdagi sayt sozlamalarida oʻzgartiriladi.',
        ],
        'dir' => [
            'title' => '“:name” papkasiga yozib boʻlmaydi',
            'text' => 'Sayt fayllarni shu yerga saqlaydi. Sayt qaysi foydalanuvchi nomidan ishlasa, oʻshani bu papkaning egasi qiling.',
        ],
    ],
    'db' => [
        'title' => 'Maʼlumotlar bazasini ulang',
        'lead' => 'Sayt oʻyinchilar, xaridlar va sozlamalarni unda saqlaydi. Baza hosting panelida bir daqiqada yaratiladi.',
        'kind' => 'Baza turi',
        'name' => 'Baza nomi',
        'user' => 'Baza foydalanuvchisi',
        'password' => 'Baza paroli',
        'password_ph' => 'Parolni qoʻying — oʻzimiz tekshiramiz',
        'owner_password' => 'Egasi hisobining paroli',
        'host' => 'Baza serveri',
        'port' => 'Port',
        'busy' => 'Ulanish tekshirilmoqda',
        'saved' => 'Baza allaqachon ulangan. Parolni qayta kiritish shart emas.',
        'guide' => 'Bu maʼlumotlarni qayerdan olish mumkin',
        'guide_note' => 'Panelga kira olmayapsizmi? Baza yaratilgach, hosting xuddi shu maʼlumotlarni xat orqali yuboradi.',
        'prefix_note' => 'Panel baza va foydalanuvchi nomi oldiga “:prefix” qoʻshadi — ularni toʻliq kiriting.',
        'ok' => [
            'empty' => 'Ulandi: :server, baza boʻsh.',
            'used' => 'Ulandi: :server. Bazada allaqachon jadvallar bor (:count ta) — sayt oʻzinikini ularning yoniga qoʻshadi.',
            'missing' => 'Ulandi: :server. “:database” bazasi hali yoʻq — oʻrnatish paytida yaratiladi.',
        ],
        'err' => [
            'name' => 'Baza nomida faqat lotin harflari, raqamlar va tagchiziq boʻlishi mumkin.',
            'name_empty' => 'Baza nomini kiriting.',
            'user_empty' => 'Baza foydalanuvchisini kiriting.',
            'host' => 'Baza serveri manzilida ortiqcha belgilar bor. Odatda bu localhost.',
            'port' => 'Port — bu son: odatda MySQL uchun 3306, PostgreSQL uchun 5432.',
            'driver' => 'Serverda PHP kengaytmasi “:driver” yoqilmagan; usiz sayt bunday bazaga ulana olmaydi.',
            'denied' => 'Foydalanuvchi yoki parol toʻgʻri kelmadi. Ularni hosting panelining maʼlumotlar bazalari boʻlimida tekshiring.',
            'unreachable' => 'Baza serveri javob bermayapti. Manzil va portni tekshiring: koʻpincha bu localhost va 3306.',
            'no_access' => 'Parol toʻgʻri, lekin foydalanuvchining “:database” bazasiga ruxsati yoʻq. Unga hosting panelida ruxsat bering.',
            'cannot_create' => '“:database” bazasi yoʻq, bu foydalanuvchi esa uni yarata olmaydi. Bazani hosting panelida yarating va qayta urinib koʻring.',
            'old' => ':server :current juda eski. :required yoki undan yangi versiya kerak.',
            'taken' => 'Bu bazaga allaqachon Flute sayti oʻrnatilgan. Boʻsh baza tanlang yoki undagi eski jadvallarni oʻchiring.',
            'unknown' => 'Bazaga ulanib boʻlmadi. Server manzili, baza nomi, foydalanuvchi va parolni tekshiring.',
        ],
    ],
    'you' => [
        'title' => 'Siz va saytingiz',
        'lead' => 'Shu akkaunt bilan saytga egasi sifatida kirasiz.',
        'email' => 'E-pochta',
        'password' => 'Parol',
        'password_ph' => 'Kamida 8 ta belgi',
        'generate' => 'Yaratish',
        'site' => 'Sayt nomi',
        'site_ph' => 'Masalan, Arena Community',
        'login' => 'Kirish uchun login',
        'url' => 'Sayt manzili',
        'timezone' => 'Vaqt mintaqasi',
        'language' => 'Sayt tili',
        'key_ok' => 'Kalit saqlandi. Sayt o\'rnatish tugagach ulanadi.',
        'key_bad' => 'Kalit toʻgʻri kelmadi. Uni flute-cms.com dagi akkauntingizdan yana bir marta nusxalang.',
        'preview' => 'Saytingizning qoralamasi. Javob berganingiz sari toʻlib boradi.',
        'owner' => 'egasi',
        'err' => [
            'email' => 'E-pochtani tekshiring: manzilda xato bor.',
            'login' => 'Login 6 tadan 20 tagacha lotin harfi, raqam, nuqta, defis yoki tagchiziqdan iborat boʻladi.',
            'password' => 'Parol kamida 8 ta belgidan iborat boʻlishi kerak.',
            'name' => 'Sayt nomini kiriting, 100 ta belgigacha.',
            'url' => 'Sayt manzili http:// yoki https:// bilan boshlanishi kerak.',
            'timezone' => 'Vaqt mintaqasini aniqlab boʻlmadi.',
            'owner' => 'Egasi akkaunti allaqachon yaratilgan. O‘rnatishni davom ettirish uchun uning parolini kiriting.',
        ],
    ],
    'game' => [
        'title' => 'Hamjamiyatingiz qaysi oʻyinni oʻynaydi',
        'lead' => 'Shu oʻyin uchun tayyor koʻrinish va sahifalarni oʻrnatamiz. Ularni keyin oʻzgartirish mumkin.',
        'database' => 'Maʼlumotlar bazasi',
        'owner' => 'Egasi',
        'install' => 'Oʻrnatish',
        'welcome' => ':game hamjamiyati',
        'none' => 'Tayyor toʻplamlar yoʻq. Sayt boʻsh holda oʻrnatiladi; koʻrinishni Studio da sozlaysiz.',
    ],
    'key' => [
        'title' => 'Flute kaliti',
        'lead' => 'flute-cms.com dagi akkauntingizdan olingan kalit tizim yangilanishlari va modullar katalogini ochadi. Bu bosqichni oʻtkazib yuborib, kalitni keyinroq boshqaruv panelida qoʻshish mumkin.',
        'label' => 'Kalit',
        'mods_title' => 'Sayt bilan birga nimalarni oʻrnatish kerak',
        'mods_wait' => 'Kalitni kiriting — darhol oʻrnatish mumkin boʻlgan modullarni koʻrsatamiz.',
        'mods_lead' => 'Belgilangan modullar saytdan keyin darhol oʻrnatiladi.',
        'mods_none' => 'Modullar katalogi hozir ochilmayapti. Modullarni keyinroq boshqaruv panelida oʻrnatish mumkin.',
        'mods_later' => 'Kalit ulandi. Modullarni admin panelidagi «Kengaytmalar» boʻlimida oʻrnatasiz.',
        'mods_recommended' => 'Oʻyiningiz uchun tavsiya etamiz',
    ],
    'server' => [
        'title' => 'Oʻyin serverini qoʻshing',
        'lead' => 'Sayt uning holati, xaritasi va oʻyinchilarini koʻrsatadi. Bu bosqichni oʻtkazib yuborib, serverni keyinroq qoʻshish mumkin.',
        'address' => 'Server manzili',
        'map' => 'Xarita',
        'players' => 'Oʻyinchilar',
        'card_wait' => 'Serveringiz shu yerda koʻrinadi',
        'online' => 'Server javob beryapti: :name.',
        'offline' => 'Server javob bermadi. Baribir uni qoʻshamiz — manzil va portni boshqaruv panelida tuzatish mumkin.',
        'bad' => 'Manzil 1.2.3.4:27015 yoki play.example.com koʻrinishida boʻladi.',
    ],
    'steam' => [
        'title' => 'Steam orqali kirish',
        'lead' => 'Oʻyinchilar saytga Steam orqali kira oladi, siz esa oʻrnatishdan soʻng darhol oʻz akkauntingizni bogʻlaysiz. Buning uchun Steam Web API kaliti kerak, u bepul. Bu bosqichni oʻtkazib yuborish mumkin.',
        'label' => 'Steam Web API kaliti',
        'get' => 'Kalitni Steam saytidan olish',
        'domain' => '“Domain Name” maydoniga :host ni kiriting.',
        'ok' => 'Kalit formati toʻgʻri. Steam uni birinchi kirishda tekshiradi.',
        'bad' => 'Steam kaliti 32 ta belgidan iborat: raqamlar va A dan F gacha harflar.',
    ],
    'cron' => [
        'title' => 'Fon vazifalarini yoqing',
        'lead' => 'Ularsiz xatlar va bildirishnomalar yuborilmaydi, yangilanishlar oʻrnatilmaydi va kechiktirilgan ishlar bajarilmaydi: xaridlar muddati tugamaydi, maʼlumotlar eksport qilinmaydi. Hosting rejalashtirgichiga har daqiqada ishga tushadigan vazifa qoʻshing.',
        'guide' => 'Vazifani qayerga qoʻshish kerak',
        'waiting' => 'Birinchi ishga tushishni kutyapmiz. Odatda bu bir daqiqagacha vaqt oladi.',
        'ok' => 'Fon vazifalari ishlayapti.',
        'later' => 'Davom etib, ularni keyinroq yoqishingiz mumkin — boshqaruv paneli eslatadi.',
        'skip' => 'Keyinroq qilaman',
        'added' => 'Oʻrnatuvchi vazifani panel rejalashtirgichiga allaqachon qoʻshgan, hech narsa qilish shart emas. U daqiqada bir marta ishga tushadi.',
    ],
    'connect' => [
        'via' => ':panel orqali',
        'manual' => 'Oʻzim qilaman',
        'lead' => 'Oʻrnatuvchi bazani oʻzi yaratadi va fon vazifalarini qoʻshadi. Buning uchun panelga kirish maʼlumotlari kerak.',
        'address' => 'Panel manzili',
        'site' => 'Sayt',
        'pick' => 'Panelda bir nechta sayt bor. Oʻrnatayotganingizni tanlang va qayta bosing.',
        'no_sites' => 'Panel bu kirish uchun birorta ham sayt koʻrsatmadi.',
        'login' => 'Panel logini',
        'secret' => 'Panel paroli',
        'hint_hestia' => 'Panel administratori kerak. Parol oʻrniga kirish kalitini ishlatish mumkin.',
        'hint_plesk' => 'Bazani istalgan Plesk foydalanuvchisi yarata oladi; vazifa va kengaytmalarni faqat server administratori qoʻshadi. Parol oʻrniga API kalitini ishlatish mumkin.',
        'guide' => 'Oʻrnatuvchi nima qiladi',
        'steps' => 'Baza va uning foydalanuvchisini ishonchli parol bilan yaratadi.
Rejalashtirgichga har daqiqada ishga tushadigan vazifa qoʻshadi.
Baza maʼlumotlarini shu yerga oʻzi yozadi — hech narsani koʻchirish shart emas.',
        'note' => 'Kirish maʼlumotlari bir marta ishlatiladi va hech qayerda saqlanmaydi.',
        'go' => 'Bazani yaratish',
        'busy' => 'Panelda baza yaratilmoqda…',
        'made' => '“:name” bazasi :panel orqali yaratildi.',
        'made_cron' => 'Fon vazifalari ham qoʻshildi.',
        'ext_via' => ':panel orqali yoqish',
        'ext_go' => 'Kengaytmalarni yoqish',
        'ext_busy' => 'Panel kengaytmalarni oʻrnatmoqda. Odatda bir daqiqadan kam vaqt ketadi; sahifa oʻzi yangilanadi.',
        'ext_left' => 'Panelda bu kengaytmalar yoʻq: :names. Ularni oʻngdagi yoʻriqnoma boʻyicha yoqing.',
        'err' => [
            'auth' => 'Panel login yoki parolni qabul qilmadi.',
            'address' => 'Oʻrnatuvchi faqat shu serverdagi panelga murojaat qiladi. 127.0.0.1 va panel portini kiriting, masalan 127.0.0.1:8888.',
            'unreachable' => 'Panel bu serverda javob bermayapti. Bu bosqichni oʻzingiz bajaring — yoʻriqnoma oʻng tomonda.',
            'rights' => 'Panel bu foydalanuvchiga bunga ruxsat bermaydi. Server administratori sifatida kiring yoki bosqichni oʻzingiz bajaring.',
            'limit' => 'Paneldagi tarifingizda bazalar yoki vazifalar limiti tugagan.',
            'exists' => 'Bunday nomli baza allaqachon bor. Uni boshqa nom bilan oʻzingiz yarating.',
            'twofa' => 'Panel kirishda kod soʻraydi, oʻrnatuvchi esa bunday kira olmaydi. Bosqichni oʻzingiz bajaring.',
            'hestia_blocked' => 'HestiaCP serverning oʻzidan kelgan soʻrovlarni qabul qilmaydi. Serverda root nomidan bajaring: v-add-sys-api-ip 127.0.0.1 — va qayta bosing.',
            'hestia_off' => 'HestiaCP da API oʻchirilgan. Uni yoqing: “Server settings”, “System”, “API”.',
            'unknown' => 'Panel xato qaytardi. Bosqichni oʻzingiz bajaring — yoʻriqnoma oʻng tomonda.',
        ],
    ],
    'run' => [
        'title' => 'Oʻrnatilmoqda',
        'lead' => 'Odatda bir daqiqadan kam vaqt ketadi. Agar biror narsa uzilib qolsa, shu sahifani qayta oching — oʻsha joydan davom etamiz.',
        'database' => 'Maʼlumotlar bazasi ulanmoqda',
        'schema' => 'Baza tayyorlanmoqda',
        'tables' => 'Jadvallar va rollar yaratilmoqda',
        'account' => 'Akkauntingiz va saytingiz yaratilmoqda',
        'starter' => 'Sahifalar va koʻrinish tayyorlanmoqda',
        'extras' => 'Server va Steam orqali kirish qoʻshilmoqda',
        'finish' => 'Hammasi ishlayotgani tekshirilmoqda',
        'failed' => 'Oʻrnatish toʻxtab qoldi',
        'retry' => 'Qayta urinish',
        'fix' => 'Javoblarni tuzatish',
        'building' => 'Sayt yigʻilmoqda.',
        'slow' => 'Hali davom etmoqda, :time o‘tdi.',
        'err' => [
            'unknown' => 'Oʻrnatishda bunday bosqich yoʻq.',
            'order' => 'Avval oldingi bosqich bajarilishi kerak. Sahifani yangilang.',
            'database' => 'Bazaga ulanishni saqlab boʻlmadi. config papkasiga yozish mumkinligini tekshiring.',
            'schema' => 'Bazani tayyorlab boʻlmadi. Tafsilotlar storage/logs da. Qayta urinib koʻring.',
            'tables' => 'Jadvallarni yaratib boʻlmadi. Tafsilotlar storage/logs da. Qayta urinib koʻring.',
            'account' => 'Akkauntni yaratib boʻlmadi. Tafsilotlar storage/logs da. Qayta urinib koʻring.',
            'starter' => 'Sahifalarni tayyorlab boʻlmadi.',
            'extras' => 'Server va Steam ni qoʻshib boʻlmadi. Ularni keyinroq boshqaruv panelida sozlash mumkin.',
            'finish' => 'Oʻrnatishni yakunlab boʻlmadi. Tafsilotlar storage/logs da.',
            'no_owner' => 'Egasi akkauntida huquqlar yoʻq. “Siz va saytingiz” bosqichiga qayting va uni qayta yarating.',
            'db_locked' => 'Egasi akkaunti allaqachon shu bazada, shuning uchun bazani hozir almashtirib bo‘lmaydi.',
            'db_lost' => 'Ma\'lumotlar bazasi javob bermayapti. Boshqasini ulash uchun egasi hisobining parolini kiriting.',
            'db_lost_old' => 'Ma\'lumotlar bazasi javob bermayapti, bu o\'rnatmada esa parolni tekshirish uchun egasi haqida yozuv yo\'q. Ulanishni config/database.php faylida tuzating.',
        ],
    ],
    'done' => [
        'title' => '“:name” sayti oʻrnatildi',
        'ready' => 'Saytingiz tayyor',
        'lead_in' => 'Siz allaqachon egasi sifatida kirgansiz.',
        'lead_out' => 'Saytga hozirgina kiritgan e-pochta va parolingiz bilan kiring — boshqaruv paneli kirgandan keyin ochiladi.',
        'admin' => 'Boshqaruv panelini ochish',
        'draft' => ':game uchun sahifalar va koʻrinish qoralama sifatida saqlangan. Muharrirni oching, koʻrib chiqing va nashr qiling.',
        'studio' => 'Muharrirni ochish',
        'steam' => 'Steam ni bogʻlash',
        'mods_run' => 'Modullar oʻrnatilmoqda, :at/:count: :name',
        'mods_ok' => 'Oʻrnatilgan modullar: :count ta.',
        'mods_unbound' => 'Modullar oʻrnatilmadi: sayt hali Flute bilan bogʻlanmagan. Uni boshqaruv panelidagi “Kengaytmalar” boʻlimida bogʻlang.',
        'mods_bad' => 'Oʻrnatilmadi: :names. Ularni boshqaruv panelidan oʻrnating, sababi oʻsha yerda koʻrinadi.',
        'site' => 'Saytni ochish',
        'next' => 'Boshqaruv panelining chap tomonida “Ishni boshlash” kutmoqda: logotip, toʻlovlar, rollar.',
        'link_title' => 'Serverni saytga bogʻlang',
        'link_text' => 'Oʻyin serveriga plaginni oʻrnating va uning konsolida buyruqni bajaring. Buyruq bir marta koʻrsatiladi — uni hozir nusxalang.',
        'link_download' => 'Plaginni yuklab olish',
    ],
    'panels' => [
        'last' => 'Nom, foydalanuvchi va parolni chapdagi maydonlarga koʻchiring.',
        'back' => 'Shu yerga qayting va “Qayta tekshirish” tugmasini bosing.',
        'fast' => [
            'db' => 'Menyuda “Management”, soʻng “Databases” boʻlimini oching.
“New database” tugmasini bosing. Nom va parol kiriting — foydalanuvchi loginini panel oʻzi toʻldiradi.',
            'ext' => 'Menyuda “Management”, soʻng “PHP” boʻlimini oching.
“PHP modules” yorligʻida saytingizning PHP versiyasini tanlang, kengaytmani toping va uning qatoridagi oʻrnatish belgisini bosing.',
            'cron' => 'Menyuda “Management”, soʻng “Scheduler” boʻlimini oching va “New task” tugmasini bosing.
“Classic mode” ga oʻting va butun qatorni “Task” maydoniga qoʻying.',
            'speed' => 'Sayt kartasini, soʻng “Settings” va “Backend (PHP, Reverse proxy, etc.)” yorligʻini oching va PHP-FPM ishlovchisini tanlang.
“Static content” yorligʻida “Enable Gzip” ni belgilang, siqish darajasini 5 qiling va “Caching period (days)” ni, masalan, 30 qilib belgilang.
“HTTPS” yorligʻida “SSL certificate (https)” maydonida sertifikatni tanlang — shundan soʻng “Enable HTTP2” mavjud boʻladi.
Redis ni “Applications” boʻlimida oʻrnating, soʻng SSH orqali uni saytga soket orqali oching, parolsiz TCP orqali emas: shunda oʻrnatuvchi sayt keshini oʻsha yerda saqlaydi.
Panel PHP sida OPcache allaqachon yoqilgan. Fayllarni qayta tekshirmasligi uchun sayt kartasida “PHP settings” ni oching, opcache.validate_timestamps ni toping va 0 qiling.',
        ],
        'isp' => [
            'db' => '“Databases” boʻlimini oching va “Create a database” tugmasini bosing.
Nom, foydalanuvchi va parol kiriting. Parolni panel oʻzi yaratib berishi mumkin.',
            'ext' => '“PHP” boʻlimini oching va saytingizning PHP versiyasini tanlang.
“Extensions” ostida kerakli kengaytma yonidagi “Install” yoki “Enable” tugmasini bosing.',
            'cron' => '“CRON jobs” boʻlimini oching va vazifa yarating.',
            'speed' => 'Sayt sozlamalarida PHP rejimini “FastCGI (Nginx + PHP-FPM)” qilib tanlang.
Oʻsha sozlamalarda siqishni 5-darajada va statik fayllar uchun keshlashni yoqing.
“PHP” boʻlimida sayt versiyasini tanlang va “Extensions” da opcache ni yoqing.
HTTP/2 ni administrator veb-server sozlamalarida yoqadi — SSL sertifikatli har bir sayt uni oladi.',
        ],
        'hestia' => [
            'db' => '“DB” yorligʻini oching va “Add Database” tugmasini bosing.
Nom, foydalanuvchi va parol kiriting.',
            'ext' => 'Serverga SSH orqali ulaning.
Quyidagi buyruqni bajaring.',
            'cron' => '“CRON” yorligʻini oching va “Add Cron Job” tugmasini bosing.',
            'speed' => '“Web” boʻlimini oching, saytni tahrirlang va Let\'s Encrypt bilan SSL ni yoqing.
PHP sozlamalari saytning PHP-FPM pulida yoki .user.ini da beriladi: quyidagi qatorlarni qoʻshing va PHP ni qayta ishga tushiring.
Redis ni SSH orqali oʻrnating (apt install redis-server) va uni saytga faqat soket orqali oching, parolsiz TCP orqali emas: shunda oʻrnatuvchi sayt keshini oʻsha yerda saqlaydi.',
        ],
        'cpanel' => [
            'db' => '“Databases” ostida “Database Wizard” ni oching.
Baza va foydalanuvchi yarating. Huquqlar bosqichida “All privileges” ni belgilang.',
            'ext' => '“Software” ostida “Select PHP Version” ni oching va kengaytmani belgilang.
Agar bunday band boʻlmasa, kengaytmalarni hosting yordam xizmati yoqadi — ularga yozing.',
            'cron' => '“Advanced” ostida “Cron Jobs” ni oching va “Add New Cron Job” tugmasini bosing.',
            'speed' => '“Software” boʻlimida “Optimize Website” ni oching va “Compress All Content” ni tanlang.
OPcache va HTTP/2 ni server administratori WHM dagi “EasyApache 4” da sozlaydi: opcache kengaytmasi va mod_http2 moduli. Umumiy hostingda qoʻllab-quvvatlash xizmatiga yozing.
cPanel da Redis ni ham administrator oʻrnatadi.',
        ],
        'plesk' => [
            'db' => '“Websites & Domains” da “Databases” ni oching va “Add Database” tugmasini bosing.
Shu oynaning oʻzida foydalanuvchi va parol yarating.',
            'ext' => '“Tools & Settings”, soʻng “PHP Settings” ni oching.
Saytingizning PHP versiyasini tanlang va “Extensions” yorligʻida kengaytmani belgilang. Bu boʻlimni faqat server administratori koʻradi.',
            'cron' => '“Websites & Domains” da “Scheduled Tasks” ni oching va “Add Task” tugmasini bosing.
“Run” da “Cron style” ni tanlang va * * * * * kiriting.',
            'speed' => '“Websites & Domains” boʻlimida saytning “PHP” sozlamalarini oching va opcache.enable ni yoqing.
Sayt uchun SSL sertifikat chiqaring: u bilan Plesk sahifalarni HTTP/2 orqali beradi va ularni brotli bilan oʻzi siqadi.
Administrator PHP va nginx ni bir yoʻla sozlashi mumkin: “Tools & Settings”, “Performance Booster”.
Redis ni server administratori oʻrnatadi (SSH orqali yoki Docker kengaytmasi bilan); oʻrnatuvchi undan faqat boshqa akkauntlar uchun yopiq soket orqali yoki parol bilan foydalanadi.',
        ],
        'own' => [
            'name' => 'Oʻz serverim',
            'db' => 'Serverga SSH orqali ulaning va MySQL konsolini oching.
Quyidagi buyruqlarni oʻz parolingiz bilan bajaring.',
            'ext' => 'Serverga SSH orqali ulaning.
Quyidagi buyruqni bajaring.',
            'cron' => 'Sayt foydalanuvchisi nomidan crontab -e ni bajaring va qatorni qoʻshing.',
            'speed' => 'Quyidagi PHP qatorlarini PHP ingizning conf.d papkasidagi faylga (masalan, 99-flute.ini) joylang va PHP-FPM ni qayta ishga tushiring.
Redis ni oʻrnating (apt install redis-server) va uni saytga faqat soket orqali oching, parolsiz TCP orqali emas: shunda oʻrnatuvchi sayt keshini oʻsha yerda saqlaydi.
nginx yoki Apache da HTTPS va HTTP/2 ni yoqing. Oʻrnatishdan soʻng admin panel serveringiz uchun tayyor qatorlarni koʻrsatadi.',
        ],
    ],
];
