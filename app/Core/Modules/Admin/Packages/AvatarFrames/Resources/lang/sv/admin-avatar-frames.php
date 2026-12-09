<?php

return [
    'title' => [
        'list' => 'Avatarramar',
        'description' => 'Dekorativa överlägg som användarna kan utrusta runt sin avatar.',
        'create' => 'Lägg till ram',
        'edit' => 'Redigera ram',
    ],
    'kinds' => [
        'packs_tab' => 'Paket',
        'frame' => [
            'tab' => 'Avatarramar',
            'title' => 'Avatarramar',
            'description' => 'Dekorativa överlägg som användarna kan utrusta runt sin avatar.',
            'create' => 'Lägg till ram',
            'edit' => 'Redigera ram',
            'image_help' => 'En PNG med genomskinlig mitt som dekorerar kanten på avataren.',
        ],
        'profile_frame' => [
            'tab' => 'Profilramar',
            'title' => 'Profilramar',
            'description' => 'Dekoration runt hela profilkortet; den hänger ut över kortets kanter.',
            'create' => 'Lägg till profilram',
            'edit' => 'Redigera profilram',
            'image_help' => 'En kvadratisk PNG/WebP/SVG med genomskinlig mitt, uppdelad 3×3: hörnen skalas aldrig och kanternas mittdelar upprepas, så den passar ett kort oavsett höjd. Håll konsten i den yttre tredjedelen av varje sida.',
        ],
        'effect' => [
            'tab' => 'Effekter',
            'title' => 'Profileffekter',
            'description' => 'En animation som spelas upp över profilkortet.',
            'create' => 'Lägg till effekt',
            'edit' => 'Redigera effekt',
            'image_help' => 'En animerad APNG/GIF/WebP i storlek med ett profilkort.',
        ],
        'nick_style' => [
            'tab' => 'Namnstilar',
            'title' => 'Namnstilar',
            'description' => 'Hur ett visningsnamn ser ut: gradient, glöd, animation, typsnitt.',
            'create' => 'Lägg till stil',
            'edit' => 'Redigera stil',
        ],
    ],
    'empty' => 'Inget här ännu.',
    'empty_hint' => 'Lägg till ett eget objekt eller installera ett färdigt paket.',
    'empty_packs' => 'Installera ett paket',
    'empty_hint_nick' => 'Lägg till den första smeknamnsstilen.',
    'unpaid' => [
        'title' => 'Betalda objekt kan inte köpas',
        'text' => 'Objekt köps från saldot, och det finns ännu inget sätt att fylla på det: ingen betalningsmetod är ansluten.',
        'action' => 'Anslut betalningar',
    ],
    'hub' => [
        'title' => 'Kosmetika',
    ],
    'buttons' => [
        'add' => 'Lägg till',
        'edit' => 'Redigera',
        'delete' => 'Ta bort',
        'toggle' => 'Aktivera / inaktivera',
    ],
    'confirms' => [
        'delete' => 'Ta bort den? Användare som har utrustat den förlorar den.',
    ],
    'stats' => [
        'total' => 'Totalt',
        'active' => 'Aktiv',
        'inactive' => 'Inaktiv',
        'sales' => 'Försäljning',
        'revenue' => 'Intäkter',
    ],
    'status' => [
        'active' => 'Aktiv',
        'inactive' => 'Inaktiv',
        'no_file' => 'Filen har inte laddats upp',
    ],
    'price' => [
        'free' => 'Gratis',
    ],
    'fields' => [
        'name' => [
            'label' => 'Namn',
            'placeholder' => 'Till exempel Gul-ram',
        ],
        'image' => [
            'label' => 'Bild',
            'help' => 'En PNG med genomskinlig mitt som dekorerar kanten på avataren.',
        ],
        'preview' => [
            'label' => 'Förhandsgranskning',
            'hint' => 'Hur namnet ser ut i mörkt och ljust tema på webbplatsen. Blått står för en rollfärg: den behålls när stilen inte anger någon egen färg.',
        ],
        'slug' => [
            'label' => 'Kod',
            'help' => 'Fylls i automatiskt från namnet. Latinska bokstäver, siffror och bindestreck; på webbplatsen blir det klassen .nick-style--code.',
        ],
        'css' => [
            'label' => 'Egen CSS',
            'help' => 'För dig som kan CSS. Antingen vanliga deklarationer (color: …; text-shadow: …) eller regler med ”&” för själva namnet: & { … }, &::before { … }, @keyframes, @media. Allt annat tas bort. Användarens namnfärg är currentColor; ändra fyllningen med -webkit-text-fill-color.',
        ],
        'font' => [
            'label' => 'Typsnitt',
            'inherit' => 'Webbplatsens standard',
        ],
        'sort' => [
            'label' => 'Sorteringsordning',
            'help' => 'Lägre nummer visas först i listan.',
        ],
        'price' => [
            'label' => 'Pris',
            'help' => '0 = gratis för alla. Annars köps det med saldo eller tilldelas av en administratör.',
        ],
        'owners' => [
            'label' => 'Ägare',
        ],
        'revenue' => [
            'label' => 'Intäkter',
        ],
        'active' => [
            'label' => 'Aktiv',
            'help' => 'Inaktiva objekt finns kvar i katalogen men kan inte användas.',
        ],
        'status' => [
            'label' => 'Status',
        ],
        'look' => [
            'label' => 'Utseende',
            'color' => 'En färg',
            'gradient' => 'Gradient',
            'animation' => 'Animation',
            'custom' => 'Egen CSS',
        ],
        'solid_color' => [
            'label' => 'Namnfärg',
        ],
        'grad_from' => [
            'label' => 'Startfärg',
        ],
        'grad_to' => [
            'label' => 'Slutfärg',
        ],
        'grad_dir' => [
            'label' => 'Riktning',
            'right' => '→ Höger',
            'down' => '↓ Nedåt',
            'diagonal' => '↘ Diagonal',
        ],
        'anim' => [
            'label' => 'Vilken animation',
            'shimmer' => 'Skimmer',
            'pulse' => 'Glöd',
            'rainbow' => 'Regnbåge',
        ],
        'anim_color' => [
            'label' => 'Huvudfärg',
        ],
        'anim_color2' => [
            'label' => 'Markeringsfärg',
        ],
        'more' => [
            'hint' => 'Egen CSS, kod och ordning i listan',
        ],
        'created_at' => [
            'label' => 'Skapad',
        ],
    ],
    'grant' => [
        'user' => 'Spelare',
        'grant' => [
            'title' => 'Tilldela en spelare',
            'description' => 'Spelaren kan använda ”:name” utan att köpa det.',
            'submit' => 'Tilldela',
        ],
        'revoke' => [
            'title' => 'Ta från en spelare',
            'description' => 'Spelaren förlorar ”:name”; ett köpt objekt som spelaren använde tas bort.',
            'submit' => 'Ta bort',
        ],
        'no_user' => 'Välj en spelare.',
        'granted' => 'Tilldelat: :name.',
        'revoked' => 'Objektet har tagits tillbaka.',
        'not_owned' => 'Spelaren äger inte detta objekt.',
    ],
    'missing' => [
        'text' => 'Det saknas filer för :count av dessa, så spelarna ser inget. Ladda ner filerna på fliken Paket.',
        'action' => 'Öppna paket',
    ],
    'ai' => [
        'title' => 'Generera med AI',
        'hint' => 'Beskriv en stil och Flute AI föreslår varianter',
        'prompt' => 'Stil du vill ha',
        'placeholder' => 'Till exempel: neoviolett med skimmer',
        'colors' => 'Färger (valfritt)',
        'add_color' => 'Färg',
        'remove_color' => 'Ta bort färg',
        'generate' => 'Generera',
        'again' => 'Fler varianter',
        'refine' => 'Förfina',
        'refine_placeholder' => 'Till exempel: gör den ljusare',
        'busy' => 'Flute AI arbetar med varianter…',
        'pick' => 'Välj en variant för att fylla i fälten nedan och ställ sedan in priset och resten som vanligt.',
        'picked' => 'Varianten kopierades till formuläret. Granska CSS:en och spara.',
        'halo' => 'En kontur lades till så att namnet syns i båda teman.',
        'prompt_required' => 'Beskriv stilen du vill ha.',
        'failed' => 'Kunde inte generera just nu. Försök igen om en stund.',
        'nothing_safe' => 'Ingen variant klarade säkerhets- och läsbarhetskontrollerna. Försök igen eller formulera om begäran.',
    ],
    'messages' => [
        'nothing_selected' => 'Inget valt',
        'created' => 'Tillagd.',
        'updated' => 'Sparad.',
        'deleted' => 'Borttagen.',
        'not_found' => 'Hittades inte.',
        'name_required' => 'Ett namn krävs.',
        'image_required' => 'En bild krävs.',
        'image_invalid' => 'Ladda upp en bild eller klistra in en länk till den.',
        'slug_invalid' => 'Endast latinska bokstäver, siffror och bindestreck.',
        'slug_taken' => 'Den här koden används redan.',
        'css_too_long' => 'CSS:en är för lång.',
        'css_empty' => 'Inget återstår av CSS:en efter kontrollen. Granska selektorer och egenskaper.',
        'look_not_built' => 'Stilen byggdes inte. Välj utseendet igen eller ladda om sidan.',
        'font_invalid' => 'Okänt typsnitt.',
    ],
];
