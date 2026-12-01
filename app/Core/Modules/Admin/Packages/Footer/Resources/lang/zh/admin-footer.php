<?php

return [
    'title' => '页脚',
    'description' => '管理页脚项目和社交链接',
    'tabs' => [
        'main_elements' => '主要项目',
        'social' => '社交网络',
    ],
    'table' => [
        'title' => '标题',
        'icon' => '图标',
        'url' => 'URL',
        'actions' => '操作',
    ],
    'sections' => [
        'main_links' => [
            'title' => '主要链接',
            'description' => '此页面列出了 Flute 中创建的所有页脚项目',
        ],
        'social_links' => [
            'title' => '页脚社交链接',
            'description' => '此页面列出了站点页脚中显示的所有社交网络',
        ],
    ],
    'buttons' => [
        'create' => '创建',
        'edit' => '编辑',
        'delete' => '删除',
    ],
    'modal' => [
        'footer_item' => [
            'create_title' => '创建页脚项目',
            'edit_title' => '编辑页脚项目',
            'fields' => [
                'title' => [
                    'label' => '标题',
                    'placeholder' => '输入项目标题',
                    'help' => '页脚项目标题',
                ],
                'icon' => [
                    'label' => '图标',
                    'placeholder' => '输入图标（例如 sl.linear.home）',
                    'help' => '图标标识符（可选）',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => '输入 URL（例如 /contact）',
                    'help' => '链接地址。如果项目有子项，请留空。',
                ],
                'new_tab' => [
                    'label' => '在新标签页中打开',
                    'help' => '仅在设置了 URL 时生效',
                ],
            ],
        ],
        'social' => [
            'create_title' => '创建社交网络',
            'edit_title' => '编辑社交网络',
            'fields' => [
                'name' => [
                    'label' => '名称',
                    'placeholder' => '输入社交网络名称',
                    'help' => '社交网络名称（例如 Discord）',
                ],
                'icon' => [
                    'label' => '图标',
                    'placeholder' => '输入图标（例如 si.brands.discord）',
                    'help' => '图标标识符，例如 "si.brands.discord"',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => '输入 URL（例如 https://discord.gg/yourpage）',
                    'help' => '指向你的社交网络页面的链接',
                ],
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => '确定要删除此页脚项目吗？',
        'delete_social' => '确定要删除此社交网络吗？',
    ],
    'messages' => [
        'url_invalid' => '链接以 /、# 或 https:// 开头',
        'url_required' => '链接为必填项',
        'invalid_sort_data' => '排序数据无效。',
        'item_created' => '页脚项目已创建。',
        'item_updated' => '页脚项目已更新。',
        'item_deleted' => '页脚项目已删除。',
        'item_not_found' => '未找到页脚项目。',
        'social_created' => '社交网络已创建。',
        'social_updated' => '社交网络已更新。',
        'social_deleted' => '社交网络已删除。',
        'social_not_found' => '未找到社交网络。',
        'item_has_children' => '无法删除页脚项目，因为它有子元素。',
    ],
    'empty' => [
        'title' => '暂无页脚项目',
        'sub' => '创建要在站点页脚中显示的项目',
        'socials' => [
            'title' => '暂无社交链接',
            'sub' => '添加指向你的社交网络的链接',
        ],
    ],
    'position' => '排序',
    'nothing_selected' => '未选择任何内容。',
    'items_tab' => '主要项目',
    'socials_tab' => '社交网络',
    'add_item' => '添加项目',
    'add_social' => '添加社交',
    'reorder_note_title' => '拖动以重新排序',
    'reorder_note_text' => '拖动把手可调整项目顺序，或将一个项目拖到另一个项目上以嵌套（最多两级）。更改会自动保存。',
    'tree_empty' => '还没有页脚项目。使用“添加项目”创建一个。',
    'preview' => [
        'title' => '页脚预览',
    ],
];
