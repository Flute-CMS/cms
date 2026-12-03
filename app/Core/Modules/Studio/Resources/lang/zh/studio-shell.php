<?php

return [
    'regions' => [
        'start' => '开始',
        'center' => '居中',
        'end' => '结束',
        'controls' => '控件',
    ],
    'fields' => [
        'holder' => '© 后的名称',
        'region' => '位置',
        'show' => '显示',
        'slot' => '小组件',
        'placement' => '展开',
    ],
    'about' => [
        'menu' => '菜单项在管理面板中设置。此处只能移动菜单。',
        'links' => '页脚栏目和链接在管理面板中设置。',
        'socials' => '社交链接列表在管理面板中设置。',
        'copyright' => '年份会自动更新。法律链接和分隔线下方的文本在管理面板中设置。',
        'edit_menu' => '编辑菜单',
        'edit_links' => '编辑链接',
        'edit_socials' => '编辑社交链接',
        'edit_footer' => '编辑页脚文本',
        'widgets' => '模块会在此处放置其页眉图标。你可以移动此位置，每个图标都在各自的模块中设置。',
        'widgets_none' => '目前还没有模块在此放置内容。',
        'widgets_more' => '未命名：另有 :count 个',
        'search' => '站内搜索',
        'widgets_others' => '另有 :count 个未命名项',
        'widgets_go' => '删除此区块也会从页眉中移除以下内容：:names。',
        'widgets_gone' => '区块已删除。以下内容也随之从页眉中移除：:names。',
        'edit_widget' => '设置：:name',
    ],
    'placements' => [
        'bottom-start' => '下方，左对齐',
        'bottom-end' => '下方，右对齐',
        'top-start' => '上方，左对齐',
        'top-end' => '上方，右对齐',
    ],
    'slots' => [
        'logo' => 'Logo 旁',
        'logo-bare' => 'Logo 旁（无背景）',
        'actions' => '页眉右侧',
    ],
    'blocks' => [
        'logo' => [
            'label' => 'Logo',
            'variants' => [
                'default' => '页眉',
                'strip' => '窄页眉',
                'sidebar' => '侧边栏',
                'footer' => '页脚',
            ],
        ],
        'widgets' => [
            'label' => '模块小组件',
            'variants' => [
                'default' => '默认',
            ],
        ],
        'nav-menu' => [
            'label' => '顶部菜单',
            'variants' => [
                'default' => '默认',
            ],
        ],
        'sidebar-menu' => [
            'label' => '侧边栏菜单',
            'variants' => [
                'default' => '默认',
            ],
        ],
        'search' => [
            'label' => '搜索',
            'variants' => [
                'default' => '按钮',
                'sidebar' => '侧边栏',
            ],
        ],
        'notifications' => [
            'label' => '通知',
            'variants' => [
                'default' => '铃铛',
            ],
        ],
        'profile' => [
            'label' => '个人资料与登录',
            'variants' => [
                'default' => '默认',
            ],
        ],
        'language' => [
            'label' => '语言',
            'variants' => [
                'default' => '页眉',
                'footer' => '页脚',
            ],
        ],
        'theme' => [
            'label' => '主题',
            'variants' => [
                'default' => '菜单',
                'segmented' => '按钮',
            ],
        ],
        'socials' => [
            'label' => '社交',
            'variants' => [
                'default' => '页脚',
                'sidebar' => '侧边栏',
            ],
        ],
        'links' => [
            'label' => '页脚链接',
            'variants' => [
                'default' => '列',
            ],
        ],
        'copyright' => [
            'label' => '版权',
            'variants' => [
                'default' => '行',
            ],
        ],
        'crumbs' => [
            'label' => '面包屑导航',
            'variants' => [
                'default' => '默认',
            ],
        ],
        'balance' => [
            'label' => '余额',
            'variants' => [
                'default' => '余额',
                'guest' => '访客充值',
            ],
        ],
    ],
];
