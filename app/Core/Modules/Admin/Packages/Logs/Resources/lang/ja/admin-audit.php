<?php

return [
    'title' => 'セキュリティ監査',
    'description' => 'サインインを含むすべてのイベントを記録した同じジャーナルです。各操作がどのIPアドレスから行われたかを確認できます。',
    'empty' => '監査エントリが見つかりません',
    'labels' => [
        'system' => 'システム',
    ],
    'stats' => [
        'total' => 'エントリ',
        'today' => '今日',
    ],
    'columns' => [
        'created_at' => '日時',
        'event' => 'イベント',
        'action' => 'アクション',
        'entity' => 'エンティティ',
        'object' => 'オブジェクト',
        'actor' => '実行者',
        'ip' => 'IP',
        'payload' => 'ペイロード',
    ],
    'filters' => [
        'all_entities' => 'すべてのオブジェクト',
    ],
];
