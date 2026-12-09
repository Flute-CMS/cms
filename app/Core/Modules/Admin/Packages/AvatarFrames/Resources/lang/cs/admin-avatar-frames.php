<?php

return [
    'title' => [
        'list' => 'Rámečky avataru',
        'description' => 'Dekorativní překryvy, které si uživatelé mohou nasadit kolem svého avataru.',
        'create' => 'Přidat rámeček',
        'edit' => 'Upravit rámeček',
    ],
    'kinds' => [
        'packs_tab' => 'Balíčky',
        'frame' => [
            'tab' => 'Rámečky avataru',
            'title' => 'Rámečky avataru',
            'description' => 'Dekorativní překryvy, které si uživatelé mohou nasadit kolem svého avataru.',
            'create' => 'Přidat rámeček',
            'edit' => 'Upravit rámeček',
            'image_help' => 'PNG s průhledným středem, které zdobí okraj avataru.',
        ],
        'profile_frame' => [
            'tab' => 'Rámečky profilu',
            'title' => 'Rámečky profilu',
            'description' => 'Dekorace kolem celé profilové karty; přesahuje přes její okraje.',
            'create' => 'Přidat rámeček profilu',
            'edit' => 'Upravit rámeček profilu',
            'image_help' => 'Čtvercový PNG/WebP/SVG s průhledným středem, dělený 3×3: rohy se nikdy neškálují a středy stran se opakují, takže sedne na kartu libovolné výšky. Grafiku držte vnější třetině každé strany.',
        ],
        'effect' => [
            'tab' => 'Efekty',
            'title' => 'Efekty profilu',
            'description' => 'Animace, která se přehrává přes profilovou kartu.',
            'create' => 'Přidat efekt',
            'edit' => 'Upravit efekt',
            'image_help' => 'Animovaný APNG/GIF/WebP o velikosti profilové karty.',
        ],
        'nick_style' => [
            'tab' => 'Styly jmen',
            'title' => 'Styly jmen',
            'description' => 'Jak vypadá zobrazované jméno: přechod, záře, animace, písmo.',
            'create' => 'Přidat styl',
            'edit' => 'Upravit styl',
        ],
    ],
    'empty' => 'Zatím je tu prázdno.',
    'empty_hint' => 'Přidejte vlastní položku nebo nainstalujte hotový balíček.',
    'empty_packs' => 'Nainstalovat balíček',
    'empty_hint_nick' => 'Přidejte první styl přezdívky.',
    'unpaid' => [
        'title' => 'Placené položky nelze koupit',
        'text' => 'Položky se kupují ze zůstatku a ten zatím nelze dobít: není připojena žádná platební metoda.',
        'action' => 'Připojit platby',
    ],
    'hub' => [
        'title' => 'Kosmetika',
    ],
    'buttons' => [
        'add' => 'Přidat',
        'edit' => 'Upravit',
        'delete' => 'Smazat',
        'toggle' => 'Zapnout / vypnout',
    ],
    'confirms' => [
        'delete' => 'Smazat? Uživatelé, kteří si ji nasadili, o ni přijdou.',
    ],
    'stats' => [
        'total' => 'Celkem',
        'active' => 'Aktivní',
        'inactive' => 'Neaktivní',
        'sales' => 'Prodeje',
        'revenue' => 'Příjmy',
    ],
    'status' => [
        'active' => 'Aktivní',
        'inactive' => 'Neaktivní',
        'no_file' => 'Soubor nebyl nahrán',
    ],
    'price' => [
        'free' => 'Zdarma',
    ],
    'fields' => [
        'name' => [
            'label' => 'Název',
            'placeholder' => 'Například zlatý rám',
        ],
        'image' => [
            'label' => 'Obrázek',
            'help' => 'PNG s průhledným středem, které zdobí okraj avataru.',
        ],
        'preview' => [
            'label' => 'Náhled',
            'hint' => 'Jak jméno vypadá v tmavém a světlém motivu webu. Modrá značí barvu role: zůstane, pokud styl nenastaví vlastní barvu.',
        ],
        'slug' => [
            'label' => 'Kód',
            'help' => 'Vyplní se automaticky z názvu. Latinská písmena, číslice a pomlčky; na webu se z něj stane třída .nick-style--code.',
        ],
        'css' => [
            'label' => 'Vlastní CSS',
            'help' => 'Pro ty, kdo umí CSS. Buď prosté deklarace (color: …; text-shadow: …), nebo pravidla s „&“ pro samotné jméno: & { … }, &::before { … }, @keyframes, @media. Cokoli jiného se zahodí. Barva jména uživatele je currentColor; výplň změňte pomocí -webkit-text-fill-color.',
        ],
        'font' => [
            'label' => 'Písmo',
            'inherit' => 'Výchozí webu',
        ],
        'sort' => [
            'label' => 'Pořadí',
            'help' => 'Nižší čísla se v seznamu zobrazují dříve.',
        ],
        'price' => [
            'label' => 'Cena',
            'help' => '0 = zdarma pro všechny. Jinak se kupuje z kreditu nebo ji přidělí administrátor.',
        ],
        'owners' => [
            'label' => 'Vlastníci',
        ],
        'revenue' => [
            'label' => 'Příjmy',
        ],
        'active' => [
            'label' => 'Aktivní',
            'help' => 'Neaktivní položky zůstávají v katalogu, ale nelze je nasadit.',
        ],
        'status' => [
            'label' => 'Stav',
        ],
        'look' => [
            'label' => 'Vzhled',
            'color' => 'Jedna barva',
            'gradient' => 'Přechod',
            'animation' => 'Animace',
            'custom' => 'Vlastní CSS',
        ],
        'solid_color' => [
            'label' => 'Barva názvu',
        ],
        'grad_from' => [
            'label' => 'Počáteční barva',
        ],
        'grad_to' => [
            'label' => 'Koncová barva',
        ],
        'grad_dir' => [
            'label' => 'Směr',
            'right' => '→ Doprava',
            'down' => '↓ Dolů',
            'diagonal' => '↘ Diagonálně',
        ],
        'anim' => [
            'label' => 'Která animace',
            'shimmer' => 'Třpyt',
            'pulse' => 'Záře',
            'rainbow' => 'Duha',
        ],
        'anim_color' => [
            'label' => 'Hlavní barva',
        ],
        'anim_color2' => [
            'label' => 'Barva zvýraznění',
        ],
        'more' => [
            'hint' => 'Vlastní CSS, kód a pořadí v seznamu',
        ],
        'created_at' => [
            'label' => 'Vytvořeno',
        ],
    ],
    'grant' => [
        'user' => 'Hráč',
        'grant' => [
            'title' => 'Přidělit hráči',
            'description' => 'Hráč může nosit „:name“ bez zakoupení.',
            'submit' => 'Přidělit',
        ],
        'revoke' => [
            'title' => 'Odebrat hráči',
            'description' => 'Hráč ztratí „:name“; zakoupená položka, kterou měl nasazenou, se mu sundá.',
            'submit' => 'Odebrat',
        ],
        'no_user' => 'Vyberte hráče.',
        'granted' => 'Přiděleno: :name.',
        'revoked' => 'Položka odebrána.',
        'not_owned' => 'Hráč tuto položku nevlastní.',
    ],
    'missing' => [
        'text' => 'Pro :count z nich chybí soubor, takže hráči nic neuvidí. Stáhněte soubory na kartě Balíčky.',
        'action' => 'Otevřít balíčky',
    ],
    'ai' => [
        'title' => 'Vygenerovat pomocí AI',
        'hint' => 'Popište styl a Flute AI navrhne varianty',
        'prompt' => 'Styl, který chcete',
        'placeholder' => 'Například: neonově fialová s třpytem',
        'colors' => 'Barvy (volitelné)',
        'add_color' => 'Barva',
        'remove_color' => 'Odebrat barvu',
        'generate' => 'Vygenerovat',
        'again' => 'Další varianty',
        'refine' => 'Upravit',
        'refine_placeholder' => 'Například: udělej to jasnější',
        'busy' => 'Flute AI pracuje na variantách…',
        'pick' => 'Vyberte variantu pro vyplnění polí níže, poté nastavte cenu a zbytek jako obvykle.',
        'picked' => 'Varianta zkopírována do formuláře. Zkontrolujte CSS a uložte.',
        'halo' => 'Byl přidán obrys, aby byl název čitelný v obou tématech.',
        'prompt_required' => 'Popište styl, který chcete.',
        'failed' => 'Teď se to nepodařilo vygenerovat. Zkuste to za chvíli znovu.',
        'nothing_safe' => 'Žádná varianta neprošla kontrolou bezpečnosti a čitelnosti. Zkuste to znovu nebo požadavek přeformulujte.',
    ],
    'messages' => [
        'nothing_selected' => 'Nic není vybráno',
        'created' => 'Přidáno.',
        'updated' => 'Uloženo.',
        'deleted' => 'Smazáno.',
        'not_found' => 'Nenalezeno.',
        'name_required' => 'Je vyžadován název.',
        'image_required' => 'Je vyžadován obrázek.',
        'image_invalid' => 'Nahrajte obrázek nebo vložte odkaz na něj.',
        'slug_invalid' => 'Pouze latinská písmena, číslice a pomlčky.',
        'slug_taken' => 'Tento kód se již používá.',
        'css_too_long' => 'CSS je příliš dlouhé.',
        'css_empty' => 'Po kontrole z CSS nic nezbylo. Zkontrolujte selektory a vlastnosti.',
        'look_not_built' => 'Styl nebyl sestaven. Zvolte vzhled znovu nebo obnovte stránku.',
        'font_invalid' => 'Neznámé písmo.',
    ],
];
