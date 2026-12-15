<?php

return [
    'title' => 'Zgłoszenia i prośby',
    'description' => 'Wszystko, co czeka na moderatora: zgłoszenia, prośby, podania i treści do przeglądu',
    'open_desk' => 'Panel moderacji',
    'columns' => [
        'item' => 'Element',
        'author' => 'Od',
        'state' => 'Stan',
        'age' => 'Kiedy',
        'claim' => 'Obsługuje',
    ],
    'claim' => [
        'free' => 'Nieprzypisane',
        'taken' => 'W trakcie',
        'mine' => 'Moje',
    ],
    'urgent' => 'Pilne',
    'waiting' => 'Oczekujące',
    'empty' => [
        'items' => 'Nic tu nie ma, wszystko ogarnięte.',
        'no_sources_title' => 'Brak kolejek',
        'no_sources_text' => 'Ta lista zapełni się, gdy zainstalujesz moduł ze zgłoszeniami, prośbami lub podaniami.',
        'no_sources_action' => 'Otwórz katalog',
        'no_access_title' => 'Brak dostępu do jakiejkolwiek kolejki',
        'no_access_text' => 'Twoja rola nie ma uprawnień do żadnej kolejki. Poproś właściciela projektu o ich nadanie.',
        'foreign_title' => 'Brak dostępu do tej kolejki',
        'foreign_text' => 'Twoja rola nie ma do niej uprawnień. Twoje własne kolejki są nadal dostępne.',
        'foreign_back' => 'Wróć do moich kolejek',
    ],
    'done' => 'Gotowe',
    'gone' => 'Ten element jest już obsłużony lub niedostępny dla Ciebie.',
    'bulk_done' => 'Przetworzono: :done. Pominięto: :skipped.',
    'none_selected' => 'Wybierz co najmniej jeden element.',
];
