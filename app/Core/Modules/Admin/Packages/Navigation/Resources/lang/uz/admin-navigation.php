<?php

return [
    'title' => 'Navigatsiya',
    'description' => 'Bu sahifa Flute da yaratilgan barcha navigatsiya elementlarini koʻrsatadi',
    'reorder_hint' => 'Elementlarni tutqichdan ushlab tartibini o\'zgartiring yoki birini boshqasiga tashlab ichma-ich joylashtiring (uch darajagacha). Yuqoriga/pastga strelkalardan ham foydalanishingiz mumkin. O\'zgarishlar avtomatik saqlanadi.',
    'preview' => [
        'title' => 'Navbar ko\'rinishi',
    ],
    'table' => [
        'title' => 'Sarlavha',
        'actions' => 'Amallar',
    ],
    'buttons' => [
        'create' => 'Element Yaratish',
        'edit' => 'Tahrirlash',
        'delete' => 'Oʻchirish',
        'move_up' => 'Yuqoriga ko\'chirish',
        'move_down' => 'Pastga ko\'chirish',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Ota-element',
            'help' => 'Bu elementni boshqasining ichiga joylashtiring. Yuqori darajadagi element uchun bo\'sh qoldiring.',
            'none' => 'Ota-element yo\'q (yuqori daraja)',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => 'Navigatsiya Elementi Yaratish',
            'edit_title' => 'Navigatsiya Elementini Tahrirlash',
            'fields' => [
                'title' => [
                    'label' => 'Sarlavha',
                    'placeholder' => 'Element sarlavasini kiriting',
                    'help' => 'Navigatsiya elementi sarlavhasi',
                ],
                'description' => [
                    'label' => 'Tavsif',
                    'placeholder' => 'Element tavsifini kiriting (ixtiyoriy)',
                    'help' => 'Navigatsiya elementi uchun ixtiyoriy tavsif',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'URL kiriting (masalan, /home)',
                    'help' => 'Havola manzili. Agar elementda bolalar boʻlsa, boʻsh qoldiring.',
                ],
                'new_tab' => [
                    'label' => 'Yangi oynada ochish',
                    'help' => 'Faqat URL belgilangan boʻlsa ishlaydi',
                ],
                'icon' => [
                    'label' => 'Ikonka',
                    'placeholder' => 'Ikonka kiriting (masalan, sl.linear.home-2)',
                ],
                'visibility_auth' => [
                    'label' => 'Koʻrinish',
                    'help' => 'Bu navigatsiya elementini kim koʻra oladi',
                    'options' => [
                        'all' => 'Hammasi',
                        'guests' => 'Faqat mehmonlar',
                        'logged_in' => 'Faqat tizimga kirganlar',
                    ],
                ],
                'visibility' => [
                    'label' => 'Koʻrsatish Turi',
                    'help' => 'Bu element qayerda koʻrsatiladi',
                    'options' => [
                        'all' => 'Hammasi',
                        'desktop' => 'Faqat desktop',
                        'mobile' => 'Faqat mobil',
                    ],
                ],
            ],
            'roles' => [
                'title' => 'Rollar',
                'help' => 'Qaysi rollar bu elementni koʻra oladi. Agar hech biri tanlanmasa, barcha foydalanuvchilarga koʻrinadi',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Ushbu navigatsiya elementini oʻchirishga ishonchingiz komilmi?',
    ],
    'messages' => [
        'url_invalid' => 'Havola /, # yoki https:// bilan boshlanadi',
        'invalid_sort_data' => 'Notoʻgʻri saralash maʻlumotlari.',
        'item_created' => 'Navigatsiya elementi muvaffaqiyatli yaratildi.',
        'item_updated' => 'Navigatsiya elementi muvaffaqiyatli yangilandi.',
        'item_deleted' => 'Navigatsiya elementi muvaffaqiyatli oʻchirildi.',
        'item_not_found' => 'Navigatsiya elementi topilmadi.',
        'item_has_children' => 'Ichki elementlari bor elementni o\'chirib bo\'lmaydi.',
        'reordered' => 'Navigatsiya tartibi yangilandi.',
        'parent_locked' => 'Bu element yuqoriroq rol uchun menyu elementi ichida. Uni faqat shu darajadagi foydalanuvchi ko\'chira oladi.',
        'delete_locked' => 'Saqlandi. Yuqoriroq rol uchun elementlar saqlab qolindi: :items. Ularni faqat shu darajadagi foydalanuvchi o\'chira oladi.',
        'too_deep' => 'Saqlanmadi. «:item» yuqoriroq rol uchun elementlarni o\'z ichiga oladi va bu joyda ular :levels darajadan chuqurroq bo\'lardi. «:item»ni yuqoriroqqa joylashtiring.',
    ],
    'empty' => [
        'title' => 'Navigatsiya elementlari yo\'q',
        'sub' => 'Sayt navigatsiyasini yaratish uchun elementlar yarating',
    ],
];
