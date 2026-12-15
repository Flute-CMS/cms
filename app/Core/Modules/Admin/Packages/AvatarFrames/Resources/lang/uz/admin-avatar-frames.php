<?php

return [
    'title' => [
        'list' => 'Avatar ramkalari',
        'description' => 'Foydalanuvchilar avatari atrofiga o\'rnatishi mumkin bo\'lgan bezak qatlamlari.',
        'create' => 'Ramka qo\'shish',
        'edit' => 'Ramkani tahrirlash',
    ],
    'kinds' => [
        'packs_tab' => 'To\'plamlar',
        'frame' => [
            'tab' => 'Avatar ramkalari',
            'title' => 'Avatar ramkalari',
            'description' => 'Foydalanuvchilar avatari atrofiga o\'rnatishi mumkin bo\'lgan bezak qatlamlari.',
            'create' => 'Ramka qo\'shish',
            'edit' => 'Ramkani tahrirlash',
            'image_help' => 'Avatar chetini bezaydigan, markazi shaffof PNG.',
        ],
        'profile_frame' => [
            'tab' => 'Profil ramkalari',
            'title' => 'Profil ramkalari',
            'description' => 'Butun profil kartasi atrofidagi bezak; u karta chetlaridan tashqariga chiqadi.',
            'create' => 'Profil ramkasini qo\'shish',
            'edit' => 'Profil ramkasini tahrirlash',
            'image_help' => 'Kvadrat, markazi shaffof PNG/WebP/SVG, 3×3 bo\'lib kesiladi: burchaklar hech qachon masshtablanmaydi, chekka o\'rtalari takrorlanadi, shuning uchun u har qanday balandlikdagi kartaga mos tushadi. Rasmni har bir tomonning tashqi uchdan bir qismida saqlang.',
        ],
        'effect' => [
            'tab' => 'Effektlar',
            'title' => 'Profil effektlari',
            'description' => 'Profil kartasi ustida ijro etiladigan animatsiya.',
            'create' => 'Effekt qo\'shish',
            'edit' => 'Effektni tahrirlash',
            'image_help' => 'Profil kartasi o\'lchamidagi animatsiyalangan APNG/GIF/WebP.',
        ],
        'nick_style' => [
            'tab' => 'Ism uslublari',
            'title' => 'Ism uslublari',
            'description' => 'Ko\'rsatiladigan ism qanday ko\'rinadi: gradient, yorqinlik, animatsiya, shrift.',
            'create' => 'Uslub qo\'shish',
            'edit' => 'Uslubni tahrirlash',
        ],
    ],
    'empty' => 'Bu yerda hali hech narsa yo\'q.',
    'empty_hint' => 'O\'z elementingizni qo\'shing yoki tayyor to\'plamni o\'rnating.',
    'empty_packs' => 'Paketni o\'rnatish',
    'empty_hint_nick' => 'Birinchi taxallus uslubini qo\'shing.',
    'unpaid' => [
        'title' => 'Pullik elementlarni sotib bo\'lmaydi',
        'text' => 'Elementlar balansdan sotib olinadi, lekin uni to\'ldirishning hozircha yo\'li yo\'q: hech qanday to\'lov usuli ulanmagan.',
        'action' => 'To\'lovlarni ulash',
    ],
    'hub' => [
        'title' => 'Kosmetika',
    ],
    'buttons' => [
        'add' => 'Qo\'shish',
        'edit' => 'Tahrirlash',
        'delete' => 'O\'chirish',
        'toggle' => 'Yoqish / o\'chirish',
    ],
    'confirms' => [
        'delete' => 'O\'chirilsinmi? Uni o\'rnatgan foydalanuvchilar undan mahrum bo\'ladi.',
    ],
    'stats' => [
        'total' => 'Jami',
        'active' => 'Faol',
        'inactive' => 'Nofaol',
        'sales' => 'Sotuvlar',
        'revenue' => 'Daromad',
    ],
    'status' => [
        'active' => 'Faol',
        'inactive' => 'Nofaol',
        'no_file' => 'Fayl yuklanmagan',
    ],
    'price' => [
        'free' => 'Bepul',
    ],
    'fields' => [
        'name' => [
            'label' => 'Nomi',
            'placeholder' => 'Masalan, Oltin ramka',
        ],
        'image' => [
            'label' => 'Rasm',
            'help' => 'Avatar chetini bezaydigan, markazi shaffof PNG.',
        ],
        'preview' => [
            'label' => 'Ko\'rinish',
            'hint' => 'Ism saytning qorong\'i va yorug\' mavzularida qanday ko\'rinadi. Ko\'k rang rol rangini bildiradi: uslub o\'z rangi belgilanmagan bo\'lsa, u saqlanib qoladi.',
        ],
        'slug' => [
            'label' => 'Kod',
            'help' => 'Nomdan avtomatik to\'ldiriladi. Lotin harflari, raqamlar va chiziqchalar; saytda u .nick-style--code klassiga aylanadi.',
        ],
        'css' => [
            'label' => 'O\'z CSS',
            'help' => 'CSS biladiganlar uchun. Oddiy e\'lonlar (color: …; text-shadow: …) yoki ismning o\'zi uchun “&” bilan qoidalar: & { … }, &::before { … }, @keyframes, @media. Boshqa hamma narsa olib tashlanadi. Foydalanuvchi ismining rangi currentColor hisoblanadi; to\'ldirishni -webkit-text-fill-color bilan o\'zgartiring.',
        ],
        'font' => [
            'label' => 'Shrift',
            'inherit' => 'Sayt standarti',
        ],
        'sort' => [
            'label' => 'Tartib',
            'help' => 'Kichik raqamlar ro\'yxatda birinchi turadi.',
        ],
        'price' => [
            'label' => 'Narx',
            'help' => '0 = hamma uchun bepul. Aks holda balansdan sotib olinadi yoki admin tomonidan beriladi.',
        ],
        'owners' => [
            'label' => 'Egalari',
        ],
        'revenue' => [
            'label' => 'Daromad',
        ],
        'active' => [
            'label' => 'Faol',
            'help' => 'Nofaol elementlar katalogda qoladi, lekin ularni kiyib bo\'lmaydi.',
        ],
        'status' => [
            'label' => 'Holat',
        ],
        'look' => [
            'label' => 'Ko\'rinish',
            'color' => 'Bir rang',
            'gradient' => 'Gradient',
            'animation' => 'Animatsiya',
            'custom' => 'O\'z CSS',
        ],
        'solid_color' => [
            'label' => 'Ism rangi',
        ],
        'grad_from' => [
            'label' => 'Boshlang\'ich rang',
        ],
        'grad_to' => [
            'label' => 'Tugash rangi',
        ],
        'grad_dir' => [
            'label' => 'Yo\'nalish',
            'right' => '→ O\'ngga',
            'down' => '↓ Pastga',
            'diagonal' => '↘ Diagonall',
        ],
        'anim' => [
            'label' => 'Qaysi animatsiya',
            'shimmer' => 'Yaltirash',
            'pulse' => 'Yorqinlik',
            'rainbow' => 'Kamalak',
        ],
        'anim_color' => [
            'label' => 'Asosiy rang',
        ],
        'anim_color2' => [
            'label' => 'Ajratuvchi rang',
        ],
        'more' => [
            'hint' => 'O\'z CSS, kod va ro\'yxatdagi tartib',
        ],
        'created_at' => [
            'label' => 'Yaratilgan',
        ],
    ],
    'grant' => [
        'user' => 'O\'yinchi',
        'grant' => [
            'title' => 'O\'yinchiga berish',
            'description' => 'O\'yinchi “:name”ni sotib olmasdan kiyishi mumkin.',
            'submit' => 'Berish',
        ],
        'revoke' => [
            'title' => 'O\'yinchidan olish',
            'description' => 'O\'yinchi “:name”dan mahrum bo\'ladi; u kiyib yurgan pullik element yechib olinadi.',
            'submit' => 'Olish',
        ],
        'no_user' => 'O\'yinchini tanlang.',
        'granted' => 'Berildi: :name.',
        'revoked' => 'Element qaytarib olindi.',
        'not_owned' => 'O\'yinchi bu elementga ega emas.',
    ],
    'missing' => [
        'text' => 'Ulardan :count tasi uchun fayl yo\'q, shuning uchun o\'yinchilar hech narsa ko\'rmaydi. Fayllarni Packs bo\'limida yuklab oling.',
        'action' => 'Packs\'ni ochish',
    ],
    'ai' => [
        'title' => 'AI bilan yaratish',
        'hint' => 'Uslubni tasvirlang va Flute AI variantlarni taklif qiladi',
        'prompt' => 'Xohlagan uslubingiz',
        'placeholder' => 'Masalan: yaltiroq binafsha neon',
        'colors' => 'Ranglar (ixtiyoriy)',
        'add_color' => 'Rang',
        'remove_color' => 'Rangni olib tashlash',
        'generate' => 'Yaratish',
        'again' => 'Ko\'proq variantlar',
        'refine' => 'Aniqlashtirish',
        'refine_placeholder' => 'Masalan: yorqinroq qiling',
        'busy' => 'Flute AI variantlar ustida ishlamoqda…',
        'pick' => 'Quyidagi maydonlarni to\'ldirish uchun variantni tanlang, so\'ng narxni va qolganini odatdagidek belgilang.',
        'picked' => 'Variant formaga ko\'chirildi. CSS\'ni ko\'rib chiqing va saqlang.',
        'halo' => 'Ism ikkala mavzuda ham o\'qilishi uchun kontur qo\'shildi.',
        'prompt_required' => 'Xohlagan uslubingizni tasvirlang.',
        'failed' => 'Hozir yaratib bo\'lmadi. Birozdan so\'ng qayta urinib ko\'ring.',
        'nothing_safe' => 'Hech bir variant xavfsizlik va o\'qilish tekshiruvlaridan o\'tmadi. Qayta urinib ko\'ring yoki so\'rovni boshqacha ifodalang.',
    ],
    'messages' => [
        'nothing_selected' => 'Hech narsa tanlanmagan',
        'created' => 'Qo\'shildi.',
        'updated' => 'Saqlandi.',
        'deleted' => 'O\'chirildi.',
        'not_found' => 'Topilmadi.',
        'name_required' => 'Nom kiritish shart.',
        'image_required' => 'Rasm kiritish shart.',
        'image_invalid' => 'Rasm yuklang yoki unga havolani joylashtiring.',
        'slug_invalid' => 'Faqat lotin harflari, raqamlar va chiziqchalar.',
        'slug_taken' => 'Bu kod allaqachon ishlatilgan.',
        'css_too_long' => 'CSS juda uzun.',
        'css_empty' => 'Tekshiruvdan so\'ng CSSdan hech narsa qolmadi. Selektorlar va xossalarni ko\'rib chiqing.',
        'look_not_built' => 'Uslub yaratilmadi. Ko\'rinishni qaytadan tanlang yoki sahifani qayta yuklang.',
        'font_invalid' => 'Noma\'lum shrift.',
    ],
];
