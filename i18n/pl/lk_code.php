<?php

return [
    'title' => 'Doładuj kodem: :gateway',
    'desc' => 'Wpisz kod kupiony u operatora płatności. Kwota doładowania zależy od kodu.',
    'desc_shop' => 'Kup kod w oknie poniżej, a następnie wpisz go w polu pod nim. Kwota doładowania zależy od kodu.',
    'field' => 'Kod',
    'submit' => 'Zrealizuj kod',
    'credited' => 'Kod przyjęty, saldo zostało doładowane.',
    'closed' => 'Doładowanie kodami jest teraz niedostępne.',
    'too_many' => 'Zbyt wiele prób użycia kodu. Spróbuj ponownie za godzinę.',
    'bad_format' => 'Kod wpisany błędnie: dozwolone są tylko litery łacińskie, cyfry, „-” i „_”.',
    'busy' => 'Ten kod jest już sprawdzany. Poczekaj kilka sekund.',
    'used' => 'Ten kod został już wykorzystany.',
    'delayed' => 'Kod został przyjęty, ale doładowanie nie przeszło. Skontaktuj się z pomocą techniczną — płatność można znaleźć po kodzie.',
    'config_fee' => 'Metoda płatności kodem nie może mieć prowizji: kod określa całą kwotę. Usuń prowizję, a następnie ją włącz.',
    'config_currency' => 'Przypisz walutę :currency do tej metody płatności: kwoty kodów są liczone w niej. Bez tego nie można jej włączyć.',
];
