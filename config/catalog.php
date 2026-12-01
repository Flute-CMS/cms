<?php

/*
 * Keywords that file a module into a category when neither the marketplace nor module.json names one; first match wins.
 * A word matches anywhere in the name or slug, or at a word start in the first sentence of the description. Plain data, edit freely.
 */
return array(
    'categories' => array(
        'payment' => array(
            0 => 'payment',
            1 => 'платеж',
            2 => 'платёж',
            3 => 'касс',
            4 => 'kassa',
            5 => 'gateway',
            6 => 'эквайринг',
            7 => 'acquiring',
            8 => 'pay',
            9 => 'pago',
            10 => 'bank',
            11 => 'банк',
            12 => 'money',
            13 => 'crypto',
            14 => 'крипт',
            15 => 'stripe',
            16 => 'heleket',
        ),
        'steam' => array(
            0 => 'steam',
        ),
        'shop' => array(
            0 => 'shop',
            1 => 'магазин',
        ),
        'game' => array(
            0 => 'stats',
            1 => 'статистик',
            2 => 'bans',
            3 => 'блокиров',
            4 => 'monitoring',
            5 => 'skin',
            6 => 'скин',
            7 => 'modes',
            8 => 'режим',
            9 => 'privilege',
            10 => 'привилег',
            11 => 'server',
            12 => 'сервер',
            13 => 'faceit',
        ),
        'content' => array(
            0 => 'faq',
            1 => 'rules',
            2 => 'правил',
            3 => 'wiki',
            4 => 'знаний',
            5 => 'hero',
            6 => 'banner',
            7 => 'баннер',
            8 => 'tabs',
            9 => 'вкладк',
            10 => 'posts',
            11 => 'запис',
        ),
        'ui' => array(
            0 => 'cookie',
            1 => 'snow',
            2 => 'lightbox',
            3 => 'popup',
            4 => 'попап',
            5 => 'announcement',
            6 => 'объявлен',
            7 => 'search',
            8 => 'поиск',
        ),
    ),
);
