<?php

return [
    'title' => '安全审计',
    'description' => '与完整日志相同，包含所有事件及登录记录：你可以查看每项操作是从哪个 IP 地址执行的。',
    'empty' => '未找到审计记录',
    'labels' => [
        'system' => '系统',
    ],
    'stats' => [
        'total' => '记录',
        'today' => '今天',
    ],
    'columns' => [
        'created_at' => '时间',
        'event' => '事件',
        'action' => '操作',
        'entity' => '实体',
        'object' => '对象',
        'actor' => '操作者',
        'ip' => 'IP',
        'payload' => '载荷',
    ],
    'filters' => [
        'all_entities' => '所有对象',
    ],
];
