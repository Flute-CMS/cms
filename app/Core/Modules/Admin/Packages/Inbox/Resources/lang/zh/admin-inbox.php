<?php

return [
    'title' => '举报与请求',
    'description' => '所有等待版主处理的内容：举报、请求、申请和待审核内容',
    'open_desk' => '审核台',
    'columns' => [
        'item' => '项目',
        'author' => '来自',
        'state' => '状态',
        'age' => '时间',
        'claim' => '处理人',
    ],
    'claim' => [
        'free' => '未认领',
        'taken' => '处理中',
        'mine' => '我的',
    ],
    'urgent' => '紧急',
    'waiting' => '等待中',
    'empty' => [
        'items' => '这里空空如也，全部处理完毕。',
        'no_sources_title' => '暂无队列',
        'no_sources_text' => '安装带有举报、请求或申请功能的模块后，此列表就会显示内容。',
        'no_sources_action' => '打开目录',
        'no_access_title' => '无权访问任何队列',
        'no_access_text' => '你的角色没有任何队列的权限。请联系项目所有者授予权限。',
        'foreign_title' => '无权访问此队列',
        'foreign_text' => '你的角色没有此队列的权限。你自己的队列仍然可以访问。',
        'foreign_back' => '返回我的队列',
    ],
    'done' => '完成',
    'gone' => '此项目已被处理或对你不可用。',
    'bulk_done' => '已处理：:done。已跳过：:skipped。',
    'none_selected' => '请至少选择一项。',
];
