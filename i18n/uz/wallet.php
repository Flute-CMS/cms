<?php

return [
    'errors' => [
        'purchases_blocked' => 'Bu hisobda xaridlar bloklangan, chunki to\'lov qaytarilgan. Balansni manfiy bo\'lmagan holatga to\'ldiring yoki administratsiyaga murojaat qiling.',
        'transfer_disabled' => 'Balans o\'tkazmalari o\'chirilgan.',
        'transfer_self' => 'O\'zingizga balans o\'tkaza olmaysiz.',
        'transfer_min' => 'Minimal o\'tkazma: :min.',
        'transfer_max' => 'Maksimal o\'tkazma: :max.',
        'transfer_daily' => '24 soatlik o\'tkazma limiti tugadi. Qolgan: :left.',
        'insufficient' => 'Balans yetarli emas.',
        'code_2fa' => 'Ikki faktorli kod noto\'g\'ri.',
        'amount_invalid' => 'O\'tkazma summasini kiriting.',
        'recipient_not_found' => 'Qabul qiluvchi topilmadi.',
        'too_many' => 'Juda ko\'p urinish. Bir daqiqa kuting.',
    ],
    'history' => [
        'chargeback' => ':tx hisob-fakturasi bo\'yicha chargeback',
        'refund' => ':tx hisob-fakturasi qaytarildi',
        'dispute_won' => ':tx hisob-fakturasi bo\'yicha nizo yutildi, summa qaytarildi',
        'transfer_out' => ':name ga o\'tkazma',
        'transfer_in' => ':name dan o\'tkazma',
    ],
    'chargeback' => [
        'admin_opened' => 'Bank :tx to\'lovi bo\'yicha nizo ochdi. Hali hech narsa yechilmadi (yoki :amount, agar ochilishda yechish yoqilgan bo\'lsa).',
        'admin_won' => ':tx to\'lovi bo\'yicha nizo yutildi. :amount qaytarildi, xarid bloki olib tashlandi.',
        'admin_title' => 'Chargeback: :name',
        'admin_blocked' => ':tx to\'lovi qaytarildi, :amount yechildi. Balans manfiyga tushdi, shuning uchun u to\'g\'rilanmaguncha xaridlar bloklangan.',
        'admin_recorded' => ':tx to\'lovi qaytarildi, :amount yechildi. Balans manfiy bo\'lmagan holatda qoldi, shuning uchun xaridlar bloklanmadi.',
        'ban_reason' => ':tx to\'lovi bo\'yicha chargeback',
    ],
    'transfer' => [
        'title' => 'Balans o\'tkazish',
        'button' => 'O\'tkazish',
        'menu_item' => 'Balans o\'tkazish',
        'recipient' => 'Qabul qiluvchi',
        'recipient_placeholder' => 'Login, ID yoki profil havolasi',
        'amount' => 'Summa',
        'code' => '2FA ilova kodi',
        'fee_hint' => 'Summa ustiga :percent% komissiya olinadi.',
        'submit' => 'O\'tkazish',
        'success' => ':name ga :amount yuborildi.',
    ],
];
