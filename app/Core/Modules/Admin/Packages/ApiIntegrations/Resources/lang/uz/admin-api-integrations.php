<?php

return [
    'buttons' => [
        'edit' => 'Tahrirlash',
        'delete' => 'O\'chirish',
    ],
    'messages' => [
        'nothing_selected' => 'Hech narsa tanlanmagan',
    ],
    'oauth' => [
        'title' => [
            'list' => 'OAuth ilovalari',
            'description' => 'O\'yinchilar ushbu saytdagi akkauntlari bilan kirishlari mumkin bo\'lgan boshqa saytlar va ilovalar.',
            'create' => 'Ilovani ro\'yxatdan o\'tkazish',
            'edit' => 'Ilovani tahrirlash',
        ],
        'empty' => 'Hozircha OAuth ilovalari yo\'q',
        'empty_hint' => 'Boshqa sayt yoki bot o\'yinchilaringizni shu yerdagi akkauntlari bilan kirishiga ruxsat berishi uchun ilovani ro\'yxatdan o\'tkazing.',
        'buttons' => [
            'add' => 'Ilovani ro\'yxatdan o\'tkazish',
            'regenerate' => 'Maxfiy kalitni almashtirish',
        ],
        'confirms' => [
            'regenerate' => 'Ushbu ilovaning maxfiy kaliti almashtirilsinmi? Eskisi darhol ishlamay qoladi.',
            'delete' => 'Ushbu ilova o\'chirilsinmi? O\'yinchilar endi u orqali kira olmaydi.',
        ],
        'reveal' => [
            'title' => 'Ilova kalitini hozir nusxalab oling',
            'text' => '":name" (ID :client_id) kaliti faqat bir marta ko\'rsatiladi. Agar uni yo\'qotib qo\'ysangiz, faqat yangisini chiqarishingiz mumkin.',
        ],
        'stats' => [
            'total' => 'Ilovalar',
            'confidential' => 'Server ilovalari',
            'public' => 'Brauzer va mobil ilovalar',
        ],
        'type' => [
            'confidential' => 'Server ilovasi',
            'public' => 'Brauzer yoki mobil ilova',
        ],
        'grants' => [
            'authorization_code' => 'O\'yinchilarni kirishga ruxsat berish',
            'refresh_token' => 'Ularni tizimda saqlash',
            'client_credentials' => 'O\'yinchisiz mustaqil ishlash',
        ],
        'scopes' => [
            'openid' => 'Kim kirganini bilish',
            'profile' => 'Ism va avatarni ko\'rish',
            'email' => 'E-pochta manzilini ko\'rish',
        ],
        'fields' => [
            'name' => [
                'label' => 'Ilova nomi',
                'placeholder' => 'Klan sayti',
                'help' => 'O\'yinchilar ilova ularni kirishga so\'raganda ushbu nomni ko\'radi.',
            ],
            'client_id' => [
                'label' => 'Ilova IDsi',
            ],
            'type' => [
                'label' => 'Turi',
            ],
            'scopes' => [
                'label' => 'Ilova nimaga kira oladi',
                'help' => 'O\'yinchi ushbu ro\'yxatni ko\'radi va kirishda unga rozilik beradi.',
            ],
            'grants' => [
                'label' => 'Ilova kirish bilan nima qila oladi',
                'help' => 'Faqat ilova ishlab chiqaruvchisi so\'rasa o\'zgartiring. O\'yinchisiz ishlash faqat server ilovalari uchun.',
            ],
            'redirect_uris' => [
                'label' => 'Qaytish manzillari',
                'help' => 'O\'yinchi kirgandan keyin qayerga yo\'naltiriladi. Ularni ilova ishlab chiqaruvchisi beradi. Manzilni kiriting va Enter tugmasini bosing; boshqa manzilga kirish rad etiladi.',
            ],
            'confidential' => [
                'label' => 'Ilova turi',
                'server' => 'Serverdagi sayt yoki bot',
                'public' => 'Brauzer yoki mobil ilova',
                'help' => 'Serverdagi sayt yoki bot maxfiy parol oladi, u saqlangandan keyin bir marta ko\'rsatiladi. Brauzer yoki mobil ilova maxfiy parolni saqlay olmaydi, shuning uchun u olmaydi.',
            ],
            'created_at' => [
                'label' => 'Yaratilgan',
            ],
        ],
        'messages' => [
            'redirect_required' => 'Kamida bitta qaytish manzilini qo\'shing, u https:// bilan boshlanishi kerak.',
            'created' => 'Ilova ro\'yxatdan o\'tkazildi. Maxfiy kalitni hoziroq nusxalab oling, u faqat bir marta ko\'rsatiladi.',
            'created_public' => 'Ilova ro\'yxatdan o\'tkazildi.',
            'updated' => 'Ilova yangilandi.',
            'deleted' => 'Ilova o\'chirildi.',
            'not_found' => 'Ilova topilmadi.',
            'secret_rotated' => 'Maxfiy kalit almashtirildi. Uni hoziroq nusxalab oling, u faqat bir marta ko\'rsatiladi.',
            'public_no_secret' => 'Brauzer va mobil ilovalarda almashtiriladigan maxfiy kalit yo\'q.',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhooklar',
            'description' => 'Sayt bu yerda biror narsa sodir bo\'lganda (to\'lov, yangi o\'yinchi) boshqa xizmatga xabar beradi, shunda u javob qaytara oladi: Discordga xabar yuborish, mukofot berish.',
            'create' => 'Webhook qo\'shish',
            'edit' => 'Webhookni tahrirlash',
        ],
        'empty' => 'Hozircha webhooklar yo\'q',
        'empty_hint' => 'Manzil qo\'shing va unga qaysi hodisalar haqida xabar berishni tanlang.',
        'buttons' => [
            'add' => 'Webhook qo\'shish',
            'test' => 'Sinov yuborish',
            'pause' => 'To\'xtatib turish',
            'resume' => 'Davom ettirish',
            'rotate' => 'Imzo kalitini almashtirish',
        ],
        'alerts' => [
            'stopped' => 'Webhook xatoliklardan keyin to\'xtatildi',
            'stopped_text' => 'Manzil ketma-ket :count marta xato berdi, shuning uchun sayt unga yuborishni to\'xtatdi. Manzilni tekshiring va webhookni davom ettiring.',
            'queue_off' => 'Webhooklar yuborilmayapti',
            'queue_off_text' => 'Vazifalar navbati ishlamayapti, shuning uchun hodisalar to‘planib qolmoqda. Diagnostikada rejalashtiruvchini tekshiring.',
            'queue_check' => 'Rejalashtiruvchini ochish',
        ],
        'confirms' => [
            'delete' => 'Bu webhook o‘chirilsinmi? U darhol hodisalarni qabul qilishni to‘xtatadi.',
            'rotate' => 'Imzo kaliti almashtirilsinmi? Eskisi darhol ishlamay qoladi, shuning uchun xizmatingizni yangilang.',
        ],
        'reveal' => [
            'title' => 'Imzo kalitini hozir nusxalab oling',
            'text' => ':url uchun kalit faqat bir marta ko\'rsatiladi. Xizmatingiz undan so\'rov shu saytdan kelganini tekshirish uchun foydalanadi.',
        ],
        'stats' => [
            'total' => 'Manzillar',
            'active' => 'Faol',
            'paused' => 'To‘xtatilgan',
        ],
        'status' => [
            'active' => 'Faol',
            'paused' => 'To‘xtatilgan',
            'failing' => 'Xato',
            'failing_hint' => 'Ketma-ket yetkazib berilmagan: :count. Muvaffaqiyatli yetkazilganda hisoblagich nolga qaytadi.',
        ],
        'groups' => [
            'everything' => 'Butun oqim',
            'players' => 'O\'yinchilar',
            'payments' => 'To\'lovlar va xaridlar',
            'moderation' => 'Moderatsiya va izohlar',
        ],
        'failures_count' => ':count marta muvaffaqiyatsizlik|:count marta muvaffaqiyatsizlik',
        'http' => [
            'no_response' => 'javob yo\'q',
            '2xx' => 'qabul qilindi',
            '3xx' => 'yo\'naltirish, webhook\'lar uni kuzatib bormaydi',
            '4xx' => 'manzil so\'rovni rad etdi',
            '5xx' => 'qabul qiluvchi tomonda xato',
            401 => 'avtorizatsiya talab qilinadi',
            403 => 'kirish taqiqlangan',
            404 => 'manzil topilmadi, URL ni tekshiring',
            405 => 'manzil bu so\'rovlarni rad etadi, URL ni tekshiring',
            410 => 'manzil o\'chirildi',
            413 => 'xabar hajmi juda katta',
            429 => 'juda ko\'p so\'rov',
        ],
        'http_short' => [
            'ok' => 'Qabul qilindi',
            'redirect' => 'Yo\'naltirildi',
            'rejected' => 'Rad etildi',
            'server_error' => 'Server xatosi',
            'no_response' => 'Javob yo\'q',
        ],
        'events' => [
            'all' => 'Barcha hodisalar, shu jumladan kelgusi hodisalar ham',
            'webhook_test' => 'Webhook sinovi',
            'user_registered' => 'Yangi o‘yinchi ro‘yxatdan o‘tdi',
            'user_updated' => 'O‘yinchi profilini o‘zgartirdi',
            'payment_completed' => 'To‘lov amalga oshirildi',
            'payment_refunded' => 'To‘lov to‘liq yoki qisman qaytarildi',
            'payment_dispute_opened' => 'To‘lovchi bankida to‘lovga e’tiroz bildirdi',
            'payment_dispute_resolved' => 'To‘lov bo‘yicha e’tiroz hal qilindi',
            'moderation_item_arrived' => 'Moderatsiya navbatiga yangi yozuv keldi',
            'comment_published' => 'Izoh hammaga ko‘rinadigan bo‘ldi',
            'player_linked' => 'O‘yin akkaunti sayt akkauntiga bog‘landi',
            'player_unlinked' => 'O‘yin akkaunti sayt akkauntidan uzildi',
            'purchase_completed' => 'Sayt balansidan biror narsa sotib olindi',
            'purchase_refunded' => 'Balans xaridi uchun to‘langan pul qaytarildi',
        ],
        'formats' => [
            'json' => 'Mening xizmatim',
            'discord' => 'Discord kanali',
        ],
        'fields' => [
            'url' => [
                'label' => 'Manzil',
                'help_json' => 'Xizmatining https:// manzili. Sayt hodisa tafsilotlarini u yerga JSON sifatida yuboradi. Saqlagandan so‘ng siz bir marta maxfiy kalit olasiz: xizmatingiz xabar haqiqatan ham shu saytdan kelganini tekshirish uchun undan foydalanadi.',
                'help_json_edit' => 'Hodisalar bu yerga JSON ko\'rinishida keladi. Imzo kaliti webhook yaratilganda ko\'rsatilgan edi; qator menyusidagi “Imzo kalitini almashtirish” orqali yangisini chiqarishingiz mumkin.',
                'help_discord' => 'Uni Discord’da nusxalang: kanal sozlamalari → Integratsiyalar → Webhooklar. Sayt o‘sha kanalga tayyor xabar joylaydi.',
            ],
            'format' => [
                'label' => 'Qayerga xabar berish',
            ],
            'events' => [
                'label' => 'Hodisalar',
                'help' => 'Bu manzilga nimalar haqida xabar berish.',
            ],
            'active' => [
                'label' => 'Faol',
                'help' => 'Webhookni o‘chirmasdan bir muddat xabar berishni to‘xtatish uchun o‘chiring.',
            ],
            'state' => [
                'label' => 'Holat',
            ],
            'failures' => [
                'label' => 'Xatoliklar',
            ],
            'last_status' => [
                'label' => 'Oxirgi holat',
            ],
            'created_at' => [
                'label' => 'Yaratilgan',
            ],
        ],
        'messages' => [
            'url_private' => 'Manzil internetdan ochiq bo\'lishi kerak. Lokal va mavjud bo\'lmagan manzillar ishlamaydi.',
            'url_https' => 'https:// bilan boshlanadigan to\'liq manzilni kiriting',
            'discord_url' => 'Discord webhook manzili https://discord.com/api/webhooks/… ko‘rinishida bo‘ladi. Uni kanal sozlamalaridan nusxalang: Integratsiyalar → Webhooklar.',
            'created_unsigned' => 'Webhook qo‘shildi.',
            'events_required' => 'Kamida bitta hodisani tanlang.',
            'created' => 'Webhook qo‘shildi. Maxfiy kalitni hoziroq nusxalang, u faqat bir marta ko‘rsatiladi.',
            'updated' => 'Webhook yangilandi.',
            'secret_rotated' => 'Imzo kaliti almashtirildi. Uni hozir nusxalab oling, faqat bir marta ko\'rsatiladi.',
            'deleted' => 'Webhook o‘chirildi.',
            'not_found' => 'Webhook topilmadi.',
            'resumed' => 'Webhook qayta yoqildi.',
            'paused' => 'Webhook to‘xtatildi.',
            'test_ok' => 'Sinov hodisasi yetib bordi, manzil :status javob berdi.',
            'test_failed' => 'Sinov hodisasi yetib bormadi: :reason',
        ],
    ],
];
