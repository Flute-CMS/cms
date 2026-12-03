<?php

return [
    'section' => 'Sahifalarni yetkazish',
    'snippet' => 'Konfiguratsiya parchasi: :target',
    'recheck' => 'Qayta tekshirish',
    'rechecked' => 'Yetkazish tekshiruvi tugadi',
    'ioncube_paths' => [
        'title' => 'ionCube Loader yo\'llarini belgilash',
        'text' => 'Loader tekshiruvini faqat shifrlangan modullar joylashgan kataloglar bilan cheklash. Ushbu qatorni saytning PHP sozlamalariga qo\'shing.',
    ],
    'builtin_server' => [
        'title' => 'Sayt PHP ning ichki serverida ishlayapti',
        'text' => 'U ishlab chiqish uchun: bir vaqtda bitta soʻrov, HTTP/2 yoʻq, siqish yoʻq. Ishlayotgan sayt uchun PHP-FPM bilan nginx yoki Apache, yoki FrankenPHP dan foydalaning.',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression yoqilgan',
        'text' => 'PHP chiqishni oʻzi siqadi, shuning uchun ikki marta siqmaslik uchun Flute va server sahifalarga tegmaydi. Uni oʻchiring — siqishni Flute yoki server oʻz zimmasiga oladi.',
    ],
    'unchecked' => [
        'title' => 'Yetkazish hali tekshirilmagan',
        'text' => 'Tekshiruv har olti soatda, tashrif buyuruvchi sahifani olgandan keyin oʻzi ishga tushadi. Uni hozir “Qayta tekshirish” tugmasi bilan ishga tushiring.',
    ],
    'probe_failed' => [
        'title' => 'Yetkazishni tekshirib boʻlmadi',
        'text' => 'Sayt sozlamalardagi manzil boʻyicha oʻziga javob bermadi (:reason). Sayt manzili toʻgʻriligini va server uni ocha olishini tekshiring.',
    ],
    'probe_status' => [
        'title' => 'Bosh sahifa :status bilan javob berdi',
        'text' => 'Tekshiruv bosh sahifani oʻqiydi. U 200 bilan javob bermaguncha (texnik ishlar, yoʻnaltirish), siqish va keshni tekshirib boʻlmaydi.',
    ],
    'double_compression' => [
        'title' => 'Sahifalar ikki marta siqilmoqda',
        'text' => 'Brauzer oʻqib boʻlmaydigan sahifa oladi. Siqish ham PHP da, ham uning ustidagi serverda yoqilgan: bittasini qoldiring — PHP chiqish siqishini yoki server konfiguratsiyasidagi ortiqcha filtrni oʻchiring.',
    ],
    'html_by_server' => [
        'title' => 'Sahifalarni server siqmoqda (:encoding)',
        'text' => 'Flute buni payqadi va ularni oʻzi siqmaydi.',
    ],
    'html_uncompressed' => [
        'title' => 'Sahifalar siqilmasdan yuborilmoqda',
        'text' => 'Har bir sahifa keragidan 4–6 marta ogʻir. Serverda siqishni yoqing — Flute buni keyingi tekshiruvda koʻradi va oʻzi siqishni toʻxtatadi.',
    ],
    'html_brotli' => [
        'title' => 'Sahifalarni PHP siqmoqda (:encoding)',
        'text' => 'Ishlaydi, lekin brotli va zstd 15–25% kichikroq, bu PHP da esa ular uchun kengaytma yoʻq. Ularni serverda yoqing — Flute buni keyingi tekshiruvda koʻradi va oʻzi siqishni toʻxtatadi.',
    ],
    'html_by_php' => [
        'title' => 'Sahifalarni PHP siqmoqda (:encoding)',
        'text' => 'Server sahifalarni siqmaydi, shuning uchun buni Flute qiladi.',
    ],
    'asset_cache' => [
        'title' => 'Uslublar va skriptlar uzoq keshlanmaydi',
        'text' => 'Manzilida versiyasi (?v=) bor fayl “public, max-age=31536000, immutable” bilan kelishi kerak, lekin “:value” oladi. Brauzer uni har tashrifda qayta yuklab oladi. Odatda server public/.htaccess ni oʻqimaydi yoki sarlavhani qayta yozadi.',
    ],
    'asset_uncompressed' => [
        'title' => 'Uslublar va skriptlar siqilmasdan yuborilmoqda',
        'text' => 'Fayllar 3–5 marta ogʻirroq yetib keladi. Serverda statik fayllarni siqishni yoqing; Flute ularning yonida tayyor .br nusxalarini allaqachon saqlaydi.',
    ],
    'asset_ok' => [
        'title' => 'Uslublar va skriptlar siqilgan (:encoding) va bir yilga keshlanadi',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => 'Uslublar va skriptlar har safar siqiladi (:encoding)',
        'text' => 'Yonida tayyor .br nusxalar bo‘lsa ham, server ularni har so‘rovda siqadi; .br taxminan 30% yengilroq. Fayl serveri ularni yuborsin.',
    ],
    'html_cache_header' => [
        'title' => 'Sahifalar kesh sarlavhasi almashtirilmoqda',
        'text' => 'Flute ETag bilan “no-cache” yuboradi, lekin brauzer “:value” oladi. Uni :edge yoki server oʻzgartiradi — u yerdagi sahifalar uchun oʻz Cache-Control qoidasini olib tashlang.',
    ],
    'html_etag' => [
        'title' => 'Sahifa ETag i yoʻlda yoʻqolmoqda',
        'text' => 'Usiz brauzer “oʻzgardimi” deb soʻray olmaydi va har safar butun sahifani yuklab oladi. Uni :edge yoki server olib tashlaydi.',
    ],
    'html_304' => [
        'title' => 'Sahifaga takroriy soʻrov 304 olmaydi',
        'text' => 'ETag yetib keladi, lekin “oʻzgarmagan” javobi brauzerga yetmaydi: uni :edge yoki server ushlab qoladi.',
    ],
    'html_revalidate' => [
        'title' => 'Sahifalar ETag orqali qayta tekshiriladi',
        'text' => 'Oʻzgarmagan sahifa tanasiz 304 sifatida qaytadi.',
    ],
    'http2' => [
        'title' => 'Sayt HTTP/1.1 orqali ishlayapti',
        'text' => 'HTTP/2 da uslublar, skriptlar va shriftlar bitta ulanish orqali parallel yuklanadi, 103 Early Hints ham ishlaydi. HTTP/2 ni HTTPS bilan birga yoqing.',
    ],
    'hints_103' => [
        'title' => '103 Early Hints yoqilgan',
        'text' => 'Sahifa tayyorlanayotganda brauzer shriftlar va asosiy uslublarni allaqachon yuklab oladi.',
    ],
    'hints_cloudflare' => [
        'title' => 'Cloudflare da Early Hints ni yoqing',
        'text' => 'Flute shriftlar va uslublarni Link sarlavhasida koʻrsatadi, Cloudflare esa uni keyingi tashrif buyuruvchilar uchun 103 ga aylantiradi: Speed → Optimization → Content Optimization → Early Hints.',
    ],
    'hints_link' => [
        'title' => 'Shriftlar va uslublar Link sarlavhasida eʼlon qilingan',
        'text' => 'Sayt oldidagi proksi yoki CDN ularni brauzerga 103 sifatida oldindan yubora oladi.',
    ],
    'hints_need_http2' => [
        'title' => 'Early Hints HTTPS ni kutmoqda',
        'text' => 'FrankenPHP 103 yubora oladi, lekin brauzerlar uni faqat HTTP/2 va HTTP/3 orqali qabul qiladi — saytni https orqali oching.',
    ],
    'hints_unavailable' => [
        'title' => 'Bu serverda 103 Early Hints mavjud emas',
        'text' => 'PHP-FPM javobdan oldin 103 yubora olmaydi. FrankenPHP (early_hints bilan nginx ortida ham) yoki Cloudflare kabi CDN buni qila oladi.',
    ],
    'environment' => [
        'title' => 'Saytni :server yetkazmoqda, :protocol',
        'text' => 'Sahifalarni kim siqishini va shriftlar hamda uslublar qanday oldindan yuborilishini Flute oʻzi hal qiladi; quyida server yana nimani yaxshiroq qilishi mumkinligi.',
    ],
    'environment_edge' => [
        'title' => 'Saytni :server yetkazmoqda, :protocol, :edge ortida',
        'text' => 'Sahifalarni kim siqishini va shriftlar hamda uslublar qanday oldindan yuborilishini Flute oʻzi hal qiladi; quyida server yana nimani yaxshiroq qilishi mumkinligi.',
    ],
    'images_no_gd' => [
        'title' => 'Rasm variantlari yaratilmayapti',
        'text' => 'Bu PHP da WebP yoki AVIF li GD yoʻq, shuning uchun eskizlar toʻliq oʻlchamli asl nusxa sifatida yuboriladi. GD kengaytmasini (php-gd paketi) oʻrnating, Flute yengil nusxalarni oʻzi yaratadi.',
    ],
    'images_no_avif' => [
        'title' => 'Rasmlar faqat WebP ga kichraytiriladi',
        'text' => 'Bu PHP dagi GD AVIF siz yigʻilgan, AVIF esa WebP dan yana 20–30% yengil. Buning uchun libavif bilan yigʻilgan GD li PHP 8.1+ kerak.',
    ],
    'images_ok' => [
        'title' => 'Rasm variantlari: :formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => 'Rasm variantlari papkasiga yozib boʻlmaydi',
        'text' => 'PHP kichraytirilgan nusxalarni :path ga joylay olmaydi, shuning uchun tashrif buyuruvchilar asl nusxalarni oladi. PHP ishlayotgan foydalanuvchiga yozish huquqini bering.',
    ],
    'avif_type' => [
        'title' => 'Server AVIF ni “:type” sifatida yubormoqda',
        'text' => 'Brauzer bunday rasmni koʻrsatmaydi. Server konfiguratsiyasiga image/avif turini qoʻshing.',
    ],
    'variants_cache' => [
        'title' => 'Rasm variantlari uzoq keshlanmaydi',
        'text' => 'Nusxa hech qachon oʻzgarmaydi (nomida asl nusxa sanasi bor), lekin “:value” bilan keladi va brauzer uni yana soʻraydi. Serverga public/.htaccess ni oʻqishga ruxsat bering yoki sarlavhani oʻzingiz oʻrnating.',
    ],
    'private_public' => [
        'title' => 'Yopiq fayllar hammaga ochiq: :folders',
        'text' => 'Yopiq fayllar va zaxira nusxalar umumiy bucketda turibdi, bucket esa butunlay o‘qish uchun ochiq: yo‘lni bilgan har kim ularni yuklab oladi. Quyidagi bucket siyosati bilan faqat assets/ ni oching yoki yopiq fayllar va nusxalarga alohida bucket bering.',
    ],
    'probe_running' => [
        'title' => 'Yetkazish tekshirilmoqda',
        'text' => 'Tekshiruv hozir ketmoqda va bir necha soniya oladi — sahifani yangilang.',
    ],
    'state_unwritable' => [
        'title' => ':path papkasiga yozib boʻlmaydi',
        'text' => 'Flute yetkazish tekshiruvi topgan narsalarni oʻsha yerda saqlaydi. PHP u yerga yoza olmaguncha siqish va kesh tekshirilmaydi.',
    ],
    'assets_unwritable' => [
        'title' => 'Kompilyatsiya qilingan uslublar va skriptlarni saqlab boʻlmaydi',
        'text' => 'Flute ularni tayyor brotli nusxalari bilan :path ga yozadi. PHP ishlayotgan foydalanuvchini shu papkaning egasi qiling.',
    ],
    'memory_limit' => [
        'title' => 'PHP xotira chegarasi past',
        'text' => 'Import, hisobotlar va yangilanishlar yarim yoʻlda toʻxtashi mumkin. Hozir :value, 128M yoki koʻproq qoʻying.',
    ],
    'max_execution_time' => [
        'title' => 'Bajarilish vaqti chegarasi qisqa',
        'text' => 'Uzoq amallar (import, zaxira nusxa, yangilanish) uzilib qoladi. Hozir :value s, 30 yoki koʻproq qoʻying.',
    ],
    'upload_max_filesize' => [
        'title' => 'Yuklash hajmi chegarasi kichik',
        'text' => ':value dan katta avatarlar, bannerlar va modul arxivlarini yuklab boʻlmaydi.',
    ],
    'post_max_size' => [
        'title' => 'POST hajmi chegarasi kichik',
        'text' => 'Katta formalar va yuklanmalar kesiladi. Hozir :value.',
    ],
    'performance_mode' => [
        'title' => 'Unumdorlik rejimi oʻchirilgan',
        'text' => 'Uni sayt sozlamalarida yoqing: DI konteyner kompilyatsiya qilinadi, konfiguratsiya va marshrutlar keshlanadi — har bir soʻrovda sezilarli yutuq.',
    ],
    'opcache' => [
        'title' => 'OPcache oʻchirilgan',
        'text' => 'OPcache siz PHP har bir soʻrovda har bir faylni qayta kompilyatsiya qiladi. Bu eng arzon tezlashtirish — kengaytmani yoqing.',
    ],
    'jit' => [
        'title' => 'JIT oʻchirilgan',
        'text' => 'Ixtiyoriy: ogʻir hisob-kitoblar uchun biroz tezlashtirish.',
    ],
    'jit_no_opcache' => [
        'title' => 'JIT mavjud emas',
        'text' => 'JIT faqat OPcache bilan birga ishlaydi, kengaytma esa oʻrnatilmagan.',
    ],
    'opcache_validate' => [
        'title' => 'OPcache har soʻrovda fayllarni qayta tekshiradi',
        'text' => 'PHP har soʻrovda har bir faylni oʻzgarishga tekshiradi. Buni oʻchiring — Flute saqlash va yangilanishlardan keyin keshni oʻzi tozalaydi.',
    ],
    'opcache_memory' => [
        'title' => 'OPcache xotirasi kam',
        'text' => 'Yuklama ostida kod keshi qayta ishga tushadi va sayt sekinlashadi. Hozir :value MB, 128 yoki koʻproq qoʻying.',
    ],
    'opcache_files' => [
        'title' => 'OPcache da fayl oʻrinlari kam',
        'text' => 'Kodning bir qismi keshlanmaydi. Hozir :value, 10000 yoki koʻproq qoʻying.',
    ],
    'opcache_interned' => [
        'title' => 'OPcache satr buferi kichik',
        'text' => 'Ixtiyoriy: takrorlanuvchi satrlar uchun kamroq xotira. Hozir :value MB.',
    ],
    'cache_array' => [
        'title' => 'Kesh soʻrovdan keyin saqlanmaydi',
        'text' => 'Kesh drayveri — “array”. Sozlamalar, vidjetlar va kompilyatsiya qilingan maʼlumotlar har soʻrovda qayta yigʻiladi. Redis yoki fayllardan foydalaning.',
    ],
    'cache_file' => [
        'title' => 'Kesh fayllarda saqlanmoqda',
        'text' => 'Ishlaydi, lekin yuklama ostida Redis ancha tezroq. Serverga Redis oʻrnating (yoki hostingdan soʻrang), soʻng CACHE_DRIVER=redis va REDIS_HOST ni yoki config/cache.php dagi drayverni oʻrnating.',
    ],
    'cache_apcu' => [
        'title' => 'Kesh APCu da saqlanadi',
        'text' => 'APCu — veb-server PHP ichidagi xotira: rejalashtiruvchi va konsol buyruqlarida o\'z nusxasi bor yoki umuman yo\'q, shuning uchun ular keshlagan narsani sayt ko\'rmaydi va «php flute cache:clear» uni tozalamaydi. Redis yoki fayllardan foydalaning.',
    ],
    'cache_fallback' => [
        'title' => 'Kesh xizmatiga ulanib boʻlmaydi',
        'text' => 'Sozlangan drayver — “:driver”, lekin ulanish muvaffaqiyatsiz — Flute fayl keshiga oʻtdi. :driver ishlayotgani va ulanish mumkinligini tekshiring.',
    ],
    'sapi' => [
        'title' => 'PHP Apache moduli sifatida ishlayapti',
        'text' => 'mod_php (odatda prefork bilan) koʻp xotira sarflaydi va workerlarni bloklaydi. Kamroq RAM va koʻproq parallel soʻrovlar uchun event MPM li PHP-FPM ga oʻting.',
    ],
    'open_basedir' => [
        'title' => 'open_basedir yoqilgan',
        'text' => 'U bilan PHP fayl yo\'llarini eslab qolmaydi va sahifalar taxminan ikki baravar sekin ochiladi. Serverda faqat sizning saytlaringiz bo\'lsa, uni xosting panelida o\'chiring yoki yordam xizmatidan so\'rang.',
    ],
    'realpath_cache' => [
        'title' => 'Fayl tizimi yoʻllari keshi kichik',
        'text' => 'Ixtiyoriy: diskka kamroq murojaat. Hozir :value.',
    ],
    'realpath_cache_ttl' => [
        'title' => 'Yoʻllar keshining amal qilish muddati qisqa',
        'text' => 'Ixtiyoriy: ishlayotgan saytda diskka kamroq murojaat. Hozir :value s.',
    ],
    'expose_php' => [
        'title' => 'PHP oʻz versiyasini oshkor qilmoqda',
        'text' => 'Har bir javob skanerlarga PHP versiyangizni aytadi.',
    ],
    'display_errors' => [
        'title' => 'Xatolar tashrif buyuruvchilarga koʻrsatilmoqda',
        'text' => 'Ishlayotgan saytda display_errors yoqilgan: xato matni yoʻllar, soʻrovlar va kalitlarni oshkor qilishi mumkin. Uni oʻchiring — xatolar loglarda qoladi.',
    ],
    'svg_renderer' => [
        'title' => 'SVG logotip ilova belgilariga aylanmadi',
        'text' => 'Bu serverdagi ImageMagick SVG’ni librsvg’siz chizadi: gradiyentlar qora chiqadi, chiziqlar yo‘qoladi, shu sababli Flute logotipdan PNG belgilar yasamadi. librsvg delegatini o‘rnating yoki belgini PNG ko‘rinishida yuklang.',
    ],
    'storage_sdk' => [
        'title' => 'Fayllar S3 ga tushmayapti',
        'text' => 'Saqlash diski s3, lekin Flysystem uchun AWS SDK o‘rnatilmagan, shuning uchun Flute fayllarni mahalliy diskda saqlaydi. Paketni sayt papkasidan o‘rnating.',
    ],
    'redis_shared' => [
        'title' => 'Bu yerdagi Redis serverdagi barcha akkauntlarga ochiq',
        'text' => 'U :where da parolsiz javob beradi, shuning uchun bu serverdagi boshqa saytlar kesh va sessiyalarni oʻqishi mumkin. Redis parol yoki faqat shu sayt ocha oladigan soket olmaguncha, Flute fayllarda qoladi.',
    ],
];
