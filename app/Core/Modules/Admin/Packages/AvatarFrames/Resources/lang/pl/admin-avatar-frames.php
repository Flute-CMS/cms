<?php

return [
    'title' => [
        'list' => 'Ramki awatara',
        'description' => 'Dekoracyjne nakładki, które użytkownicy mogą założyć wokół swojego awatara.',
        'create' => 'Dodaj ramkę',
        'edit' => 'Edytuj ramkę',
    ],
    'kinds' => [
        'packs_tab' => 'Pakiety',
        'frame' => [
            'tab' => 'Ramki awatara',
            'title' => 'Ramki awatara',
            'description' => 'Dekoracyjne nakładki, które użytkownicy mogą założyć wokół swojego awatara.',
            'create' => 'Dodaj ramkę',
            'edit' => 'Edytuj ramkę',
            'image_help' => 'PNG z przezroczystym środkiem, który zdobi krawędź awatara.',
        ],
        'profile_frame' => [
            'tab' => 'Ramki profilu',
            'title' => 'Ramki profilu',
            'description' => 'Dekoracja wokół całej karty profilu; wystaje poza jej krawędzie.',
            'create' => 'Dodaj ramkę profilu',
            'edit' => 'Edytuj ramkę profilu',
            'image_help' => 'Kwadratowy PNG/WebP/SVG z przezroczystym środkiem, cięty 3×3: narożniki nigdy się nie skalują, a środki krawędzi się powtarzają, więc pasuje do karty o dowolnej wysokości. Trzymaj grafikę w zewnętrznej trzeciej części każdego boku.',
        ],
        'effect' => [
            'tab' => 'Efekty',
            'title' => 'Efekty profilu',
            'description' => 'Animacja odtwarzana na karcie profilu.',
            'create' => 'Dodaj efekt',
            'edit' => 'Edytuj efekt',
            'image_help' => 'Animowany APNG/GIF/WebP o rozmiarze karty profilu.',
        ],
        'nick_style' => [
            'tab' => 'Style nazw',
            'title' => 'Style nazw',
            'description' => 'Jak wygląda wyświetlana nazwa: gradient, poświata, animacja, czcionka.',
            'create' => 'Dodaj styl',
            'edit' => 'Edytuj styl',
        ],
    ],
    'empty' => 'Nic tu jeszcze nie ma.',
    'empty_hint' => 'Dodaj własny element lub zainstaluj gotowy pakiet.',
    'empty_packs' => 'Zainstaluj pakiet',
    'empty_hint_nick' => 'Dodaj pierwszy styl nicku.',
    'unpaid' => [
        'title' => 'Płatnych elementów nie można kupić',
        'text' => 'Elementy kupuje się z salda, a nie ma jeszcze sposobu na jego doładowanie: nie podłączono żadnej metody płatności.',
        'action' => 'Podłącz płatności',
    ],
    'hub' => [
        'title' => 'Ozdoby',
    ],
    'buttons' => [
        'add' => 'Dodaj',
        'edit' => 'Edytuj',
        'delete' => 'Usuń',
        'toggle' => 'Włącz / wyłącz',
    ],
    'confirms' => [
        'delete' => 'Usunąć? Użytkownicy, którzy to założyli, stracą to.',
    ],
    'stats' => [
        'total' => 'Łącznie',
        'active' => 'Aktywne',
        'inactive' => 'Nieaktywne',
        'sales' => 'Sprzedaż',
        'revenue' => 'Przychód',
    ],
    'status' => [
        'active' => 'Aktywne',
        'inactive' => 'Nieaktywne',
        'no_file' => 'Nie przesłano pliku',
    ],
    'price' => [
        'free' => 'Bezpłatne',
    ],
    'fields' => [
        'name' => [
            'label' => 'Nazwa',
            'placeholder' => 'Na przykład złota ramka',
        ],
        'image' => [
            'label' => 'Obraz',
            'help' => 'PNG z przezroczystym środkiem, który zdobi krawędź awatara.',
        ],
        'preview' => [
            'label' => 'Podgląd',
            'hint' => 'Jak nazwa wygląda w ciemnym i jasnym motywie strony. Niebieski oznacza kolor roli: pozostaje, gdy styl nie ustawia własnego koloru.',
        ],
        'slug' => [
            'label' => 'Kod',
            'help' => 'Uzupełniany automatycznie na podstawie nazwy. Litery łacińskie, cyfry i myślniki; na stronie staje się klasą .nick-style--code.',
        ],
        'css' => [
            'label' => 'Własny CSS',
            'help' => 'Dla tych, którzy znają CSS. Albo zwykłe deklaracje (color: …; text-shadow: …), albo reguły z „&” dla samej nazwy: & { … }, &::before { … }, @keyframes, @media. Wszystko inne jest odrzucane. Kolorem nazwy użytkownika jest currentColor; zmień wypełnienie przez -webkit-text-fill-color.',
        ],
        'font' => [
            'label' => 'Czcionka',
            'inherit' => 'Domyślna strony',
        ],
        'sort' => [
            'label' => 'Kolejność',
            'help' => 'Niższe liczby są wyświetlane wyżej na liście.',
        ],
        'price' => [
            'label' => 'Cena',
            'help' => '0 = darmowe dla wszystkich. W przeciwnym razie kupowane za saldo lub przyznawane przez administratora.',
        ],
        'owners' => [
            'label' => 'Posiadacze',
        ],
        'revenue' => [
            'label' => 'Przychód',
        ],
        'active' => [
            'label' => 'Aktywne',
            'help' => 'Nieaktywne elementy pozostają w katalogu, ale nie można ich założyć.',
        ],
        'status' => [
            'label' => 'Status',
        ],
        'look' => [
            'label' => 'Wygląd',
            'color' => 'Jeden kolor',
            'gradient' => 'Gradient',
            'animation' => 'Animacja',
            'custom' => 'Własny CSS',
        ],
        'solid_color' => [
            'label' => 'Kolor nazwy',
        ],
        'grad_from' => [
            'label' => 'Kolor początkowy',
        ],
        'grad_to' => [
            'label' => 'Kolor końcowy',
        ],
        'grad_dir' => [
            'label' => 'Kierunek',
            'right' => '→ W prawo',
            'down' => '↓ W dół',
            'diagonal' => '↘ Po skosie',
        ],
        'anim' => [
            'label' => 'Jaka animacja',
            'shimmer' => 'Połysk',
            'pulse' => 'Blask',
            'rainbow' => 'Tęcza',
        ],
        'anim_color' => [
            'label' => 'Kolor główny',
        ],
        'anim_color2' => [
            'label' => 'Kolor podświetlenia',
        ],
        'more' => [
            'hint' => 'Własny CSS, kod i kolejność na liście',
        ],
        'created_at' => [
            'label' => 'Utworzono',
        ],
    ],
    'grant' => [
        'user' => 'Gracz',
        'grant' => [
            'title' => 'Przyznaj graczowi',
            'description' => 'Gracz może nosić „:name” bez kupowania.',
            'submit' => 'Przyznaj',
        ],
        'revoke' => [
            'title' => 'Odbierz graczowi',
            'description' => 'Gracz traci „:name”; kupiony element, który nosił, zostaje zdjęty.',
            'submit' => 'Odbierz',
        ],
        'no_user' => 'Wybierz gracza.',
        'granted' => 'Przyznano: :name.',
        'revoked' => 'Element odebrany.',
        'not_owned' => 'Gracz nie posiada tego elementu.',
    ],
    'missing' => [
        'text' => 'Brak plików dla :count z nich, więc gracze nic nie widzą. Pobierz pliki w zakładce Pakiety.',
        'action' => 'Otwórz pakiety',
    ],
    'ai' => [
        'title' => 'Generuj z AI',
        'hint' => 'Opisz styl, a Flute AI zaproponuje warianty',
        'prompt' => 'Styl, jaki chcesz',
        'placeholder' => 'Na przykład: neonowy fiolet z połyskiem',
        'colors' => 'Kolory (opcjonalnie)',
        'add_color' => 'Kolor',
        'remove_color' => 'Usuń kolor',
        'generate' => 'Generuj',
        'again' => 'Więcej wariantów',
        'refine' => 'Dopracuj',
        'refine_placeholder' => 'Na przykład: zrób jaśniejszy',
        'busy' => 'Flute AI pracuje nad wariantami…',
        'pick' => 'Wybierz wariant, aby wypełnić pola poniżej, a następnie ustaw cenę i resztę jak zwykle.',
        'picked' => 'Wariant skopiowany do formularza. Sprawdź CSS i zapisz.',
        'halo' => 'Dodano obrys, aby nazwa była czytelna w obu motywach.',
        'prompt_required' => 'Opisz styl, jaki chcesz.',
        'failed' => 'Nie można teraz wygenerować. Spróbuj ponownie za chwilę.',
        'nothing_safe' => 'Żaden wariant nie przeszedł kontroli bezpieczeństwa i czytelności. Spróbuj ponownie lub przeformułuj prośbę.',
    ],
    'messages' => [
        'nothing_selected' => 'Nic nie wybrano',
        'created' => 'Dodano.',
        'updated' => 'Zapisano.',
        'deleted' => 'Usunięto.',
        'not_found' => 'Nie znaleziono.',
        'name_required' => 'Nazwa jest wymagana.',
        'image_required' => 'Obraz jest wymagany.',
        'image_invalid' => 'Prześlij obraz lub wklej link do niego.',
        'slug_invalid' => 'Tylko litery łacińskie, cyfry i myślniki.',
        'slug_taken' => 'Ten kod jest już używany.',
        'css_too_long' => 'CSS jest zbyt długi.',
        'css_empty' => 'Po sprawdzeniu nic nie zostało z CSS. Sprawdź selektory i właściwości.',
        'look_not_built' => 'Styl nie został zbudowany. Wybierz wygląd ponownie lub odśwież stronę.',
        'font_invalid' => 'Nieznana czcionka.',
    ],
];
