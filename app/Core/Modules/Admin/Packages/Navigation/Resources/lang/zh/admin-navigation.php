<?php

return [
    'title' => '导航',
    'description' => '此页面列出了在 Flute 中创建的所有导航项',
    'reorder_hint' => '拖动把手可重新排序，或将一项拖到另一项上以嵌套（最多三级）。也可使用上下箭头。更改会自动保存。',
    'preview' => [
        'title' => '导航栏预览',
    ],
    'table' => [
        'title' => '标题',
        'actions' => '操作',
    ],
    'buttons' => [
        'create' => '创建项目',
        'edit' => '编辑',
        'delete' => '删除',
        'move_up' => '上移',
        'move_down' => '下移',
    ],
    'fields' => [
        'parent' => [
            'label' => '父级项目',
            'help' => '将此项目嵌套到另一个项目下。留空则为顶级项目。',
            'none' => '无父级（顶级）',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => '创建导航项',
            'edit_title' => '编辑导航项',
            'fields' => [
                'title' => [
                    'label' => '标题',
                    'placeholder' => '输入项目标题',
                    'help' => '导航项标题',
                ],
                'description' => [
                    'label' => '描述',
                    'placeholder' => '输入项目描述（可选）',
                    'help' => '导航项的可选描述',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => '输入 URL（例如 /home）',
                    'help' => '链接地址。如果项目有子项，请留空。',
                ],
                'new_tab' => [
                    'label' => '在新标签页中打开',
                    'help' => '仅在设置了 URL 时有效',
                ],
                'icon' => [
                    'label' => '图标',
                    'placeholder' => '输入图标（例如 sl.linear.home-2）',
                ],
                'visibility_auth' => [
                    'label' => '可见性',
                    'help' => '谁可以看到此导航项',
                    'options' => [
                        'all' => '所有人',
                        'guests' => '仅访客',
                        'logged_in' => '仅已登录用户',
                    ],
                ],
                'visibility' => [
                    'label' => '显示类型',
                    'help' => '此项目的显示位置',
                    'options' => [
                        'all' => '全部',
                        'desktop' => '仅桌面端',
                        'mobile' => '仅移动端',
                    ],
                ],
            ],
            'roles' => [
                'title' => '角色',
                'help' => '哪些角色可以看到此项目。如果未选择，则对所有用户可见',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => '确定要删除此导航项吗？',
    ],
    'messages' => [
        'url_invalid' => '链接以 /、# 或 https:// 开头',
        'invalid_sort_data' => '排序数据无效。',
        'item_created' => '导航项已创建。',
        'item_updated' => '导航项已更新。',
        'item_deleted' => '导航项已删除。',
        'item_not_found' => '未找到导航项。',
        'item_has_children' => '无法删除含有子元素的项目。',
        'reordered' => '导航顺序已更新。',
        'parent_locked' => '此项目位于更高角色的菜单项内。只有该级别的用户才能将其移出。',
        'delete_locked' => '已保存。更高角色的项目已保留：:items。只有该级别的用户才能删除它们。',
        'too_deep' => '未保存。「:item」包含更高角色的项目，在此位置它们将超过 :levels 级深度。请将「:item」放到更高位置。',
    ],
    'empty' => [
        'title' => '没有导航项',
        'sub' => '创建项目以构建站点导航',
    ],
];
