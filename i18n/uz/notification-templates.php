<?php

return [
    'vars' => [
        'account' => 'Hisob',
        'name' => 'Foydalanuvchi nomi',
        'ip' => 'IP manzil',
        'device' => 'Qurilma / brauzer',
        'time' => 'Sana va vaqt',
        'amount' => 'Miqdor',
        'balance' => 'Joriy balans',
        'sender' => 'Yuboruvchi',
        'gateway' => 'To‘lov usuli',
        'transaction_id' => 'Tranzaksiya ID',
        'item' => 'Rol yoki element',
        'date' => 'Amal qilish muddati',
        'url' => 'Havola',
    ],
    'welcome' => [
        'label' => 'Ro\'yxatdan o\'tganingiz uchun xush kelibsiz',
        'title' => 'Xush kelibsiz, {name}!',
        'content' => 'Ro‘yxatdan o‘tganingiz uchun rahmat. Xush kelibsiz!',
    ],
    'new_device_login' => [
        'title' => 'Yangi qurilmadan kirish',
        'content' => 'Yangi qurilmadan kirish aniqlandi: {device} (IP: {ip}), vaqt: {time}. Agar bu siz bo‘lmasangiz, parolingizni darhol o‘zgartiring.',
    ],
    'password_changed' => [
        'title' => 'Parol o‘zgartirildi',
        'content' => 'Parolingiz {time} da o‘zgartirildi. Agar bu o‘zgarishni siz qilmagan bo‘lsangiz, darhol qo‘llab-quvvatlash xizmatiga murojaat qiling.',
    ],
    'owner_recovered' => [
        'title' => 'Egasining kirish huquqi tiklandi',
        'content' => '{account} hisobining paroli serverdagi fayl tekshiruvi orqali o‘zgartirildi. Vaqt: {time}, manzil: {ip}. Agar bu siz bo‘lmasangiz, parolni o‘zgartiring va sayt fayllarini kim tahrirlay olishini tekshiring.',
    ],
    'payment_success' => [
        'title' => 'To‘lov muvaffaqiyatli',
        'content' => '{gateway} orqali {amount} miqdoridagi to‘lovingiz amalga oshirildi. Tranzaksiya: {transaction_id}.',
        'view_history' => 'To‘lovlar tarixi',
    ],
    'balance_topup' => [
        'title' => 'Balans to‘ldirildi',
        'content' => 'Balansingiz {amount} ga to‘ldirildi. Joriy balans: {balance}.',
    ],
    'payment_refunded' => [
        'label' => 'To\'lovni qaytarish',
        'title' => '{transaction_id} hisob-fakturasini qaytarish',
        'content' => '{transaction_id} to‘lovi qaytarildi ({amount}). U hisobiga qo‘shilgan mablag‘ balansingizdan yechib olindi.',
    ],
    'purchases_unblocked' => [
        'title' => 'Xaridlar yana mavjud',
        'content' => 'Qaytarilgan to‘lov yopildi, shuning uchun xaridlar blokirovkasi olib tashlandi.',
    ],
    'balance_transfer_received' => [
        'title' => 'O‘tkazma qabul qilindi',
        'content' => '{sender} sizga {amount} yubordi.',
    ],
    'invoice_created' => [
        'title' => 'Hisob-faktura yaratildi',
        'content' => '{gateway} orqali {amount} uchun hisob-faktura yaratildi. Balansingizni to‘ldirish uchun to‘lovni yakunlang.',
        'pay_now' => 'Hozir to‘lash',
    ],
    'email_verified' => [
        'title' => 'Email tasdiqlandi',
        'content' => 'Email manzilingiz tasdiqlandi. Endi barcha imkoniyatlar mavjud.',
    ],
    'grant_expiring' => [
        'label' => 'Xarid tez orada tugaydi',
        'title' => 'Muddati yaqinlashmoqda: {item}',
        'content' => '«{item}» {date} gacha amal qiladi. Kirishni saqlab qolish uchun uni yangilang.',
    ],
    'grant_expired' => [
        'label' => 'Xarid muddati tugadi',
        'title' => 'Muddati tugadi: {item}',
        'content' => '«{item}» {date} da muddati tugadi va hisobingizdan olib tashlandi.',
    ],
    'data_export_ready' => [
        'title' => 'Ma’lumotlaringiz tayyor',
        'content' => 'Ma’lumotlaringiz arxivi tayyor. Havola ushbu hisobga kirgan holda ishlaydi.',
        'download' => 'Arxivni yuklab olish',
    ],
    'email' => [
        'footer' => 'Ushbu xatni {site_name} saytida hisobingiz bo‘lgani uchun oldingiz. Bildirishnomalarni boshqarish: {unsubscribe_url}',
    ],
];
