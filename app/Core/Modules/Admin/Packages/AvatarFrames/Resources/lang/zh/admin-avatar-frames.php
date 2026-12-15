<?php

return [
    'title' => [
        'list' => '头像框',
        'description' => '用户可以装备在头像周围的装饰性覆盖层。',
        'create' => '添加头像框',
        'edit' => '编辑头像框',
    ],
    'kinds' => [
        'packs_tab' => '资源包',
        'frame' => [
            'tab' => '头像框',
            'title' => '头像框',
            'description' => '用户可以装备在头像周围的装饰性覆盖层。',
            'create' => '添加头像框',
            'edit' => '编辑头像框',
            'image_help' => '中心透明的 PNG，用于装饰头像边缘。',
        ],
        'profile_frame' => [
            'tab' => '资料卡框',
            'title' => '资料卡框',
            'description' => '装饰整个资料卡的边框，会超出卡片边缘。',
            'create' => '添加资料卡框',
            'edit' => '编辑资料卡框',
            'image_help' => '中心透明的方形 PNG/WebP/SVG，按 3×3 切片：四角不缩放，边缘中段重复，因此可适配任意高度的卡片。请将图案保留在每条边的外侧三分之一内。',
        ],
        'effect' => [
            'tab' => '特效',
            'title' => '资料卡特效',
            'description' => '在资料卡上播放的动画。',
            'create' => '添加特效',
            'edit' => '编辑特效',
            'image_help' => '与资料卡尺寸相同的动画 APNG/GIF/WebP。',
        ],
        'nick_style' => [
            'tab' => '昵称样式',
            'title' => '昵称样式',
            'description' => '显示名称的外观：渐变、发光、动画、字体。',
            'create' => '添加样式',
            'edit' => '编辑样式',
        ],
    ],
    'empty' => '这里还没有内容。',
    'empty_hint' => '添加你自己的项目或安装现成的资源包。',
    'empty_packs' => '安装头像框包',
    'empty_hint_nick' => '添加第一个昵称样式。',
    'unpaid' => [
        'title' => '付费项目无法购买',
        'text' => '项目需从余额购买，但目前还无法充值：尚未连接任何支付方式。',
        'action' => '连接支付',
    ],
    'hub' => [
        'title' => '外观装饰',
    ],
    'buttons' => [
        'add' => '添加',
        'edit' => '编辑',
        'delete' => '删除',
        'toggle' => '启用 / 禁用',
    ],
    'confirms' => [
        'delete' => '确定删除？已装备它的用户将失去它。',
    ],
    'stats' => [
        'total' => '总计',
        'active' => '启用',
        'inactive' => '停用',
        'sales' => '销量',
        'revenue' => '收入',
    ],
    'status' => [
        'active' => '启用',
        'inactive' => '停用',
        'no_file' => '文件未上传',
    ],
    'price' => [
        'free' => '免费',
    ],
    'fields' => [
        'name' => [
            'label' => '名称',
            'placeholder' => '例如：金色头像框',
        ],
        'image' => [
            'label' => '图片',
            'help' => '中心透明的 PNG，用于装饰头像边缘。',
        ],
        'preview' => [
            'label' => '预览',
            'hint' => '名称在深色和浅色站点主题下的外观。蓝色代表角色颜色：当样式未设置自己的颜色时，它会保留。',
        ],
        'slug' => [
            'label' => '代码',
            'help' => '根据名称自动填充。仅限拉丁字母、数字和连字符；在站点上会变成类 .nick-style--code。',
        ],
        'css' => [
            'label' => '自定义 CSS',
            'help' => '适合了解 CSS 的用户。可以是普通声明（color: …; text-shadow: …），也可以是针对名称本身的规则，用“&”表示：& { … }、&::before { … }、@keyframes、@media。其他内容会被丢弃。用户名称颜色为 currentColor；使用 -webkit-text-fill-color 更改填充色。',
        ],
        'font' => [
            'label' => '字体',
            'inherit' => '站点默认',
        ],
        'sort' => [
            'label' => '排序',
            'help' => '数字越小，在列表中越靠前。',
        ],
        'price' => [
            'label' => '价格',
            'help' => '0 = 所有人免费。否则需用余额购买或由管理员授予。',
        ],
        'owners' => [
            'label' => '拥有者',
        ],
        'revenue' => [
            'label' => '收入',
        ],
        'active' => [
            'label' => '启用',
            'help' => '停用的物品仍保留在目录中，但无法装备。',
        ],
        'status' => [
            'label' => '状态',
        ],
        'look' => [
            'label' => '外观',
            'color' => '单色',
            'gradient' => '渐变',
            'animation' => '动画',
            'custom' => '自定义 CSS',
        ],
        'solid_color' => [
            'label' => '名称颜色',
        ],
        'grad_from' => [
            'label' => '起始颜色',
        ],
        'grad_to' => [
            'label' => '结束颜色',
        ],
        'grad_dir' => [
            'label' => '方向',
            'right' => '→ 向右',
            'down' => '↓ 向下',
            'diagonal' => '↘ 对角',
        ],
        'anim' => [
            'label' => '选择动画',
            'shimmer' => '微光',
            'pulse' => '发光',
            'rainbow' => '彩虹',
        ],
        'anim_color' => [
            'label' => '主色',
        ],
        'anim_color2' => [
            'label' => '高亮色',
        ],
        'more' => [
            'hint' => '自定义 CSS、代码及列表排序',
        ],
        'created_at' => [
            'label' => '创建时间',
        ],
    ],
    'grant' => [
        'user' => '玩家',
        'grant' => [
            'title' => '授予玩家',
            'description' => '该玩家无需购买即可佩戴“:name”。',
            'submit' => '授予',
        ],
        'revoke' => [
            'title' => '从玩家处收回',
            'description' => '该玩家将失去“:name”；若其佩戴的是付费物品，将被卸下。',
            'submit' => '收回',
        ],
        'no_user' => '选择一位玩家。',
        'granted' => '已授予：:name。',
        'revoked' => '物品已收回。',
        'not_owned' => '该玩家不拥有此物品。',
    ],
    'missing' => [
        'text' => '其中 :count 个物品缺少文件，玩家将看不到任何内容。请在“资源包”标签页下载文件。',
        'action' => '打开资源包',
    ],
    'ai' => [
        'title' => '用 AI 生成',
        'hint' => '描述一种风格，Flute AI 会为你推荐变体',
        'prompt' => '你想要的风格',
        'placeholder' => '例如：带微光的霓虹紫',
        'colors' => '颜色（可选）',
        'add_color' => '颜色',
        'remove_color' => '移除颜色',
        'generate' => '生成',
        'again' => '更多变体',
        'refine' => '优化',
        'refine_placeholder' => '例如：让它更亮一些',
        'busy' => 'Flute AI 正在生成变体…',
        'pick' => '选择一个变体以填充下方字段，然后照常设置价格和其他选项。',
        'picked' => '变体已复制到表单中。请检查 CSS 后保存。',
        'halo' => '已添加描边，使名称在两种主题下都清晰可读。',
        'prompt_required' => '描述你想要的风格。',
        'failed' => '暂时无法生成，请稍后再试。',
        'nothing_safe' => '没有变体通过安全性和可读性检查。请重试或修改请求。',
    ],
    'messages' => [
        'nothing_selected' => '未选择任何内容',
        'created' => '已添加。',
        'updated' => '已保存。',
        'deleted' => '已删除。',
        'not_found' => '未找到。',
        'name_required' => '名称为必填项。',
        'image_required' => '图片为必填项。',
        'image_invalid' => '上传图片或粘贴图片链接。',
        'slug_invalid' => '仅允许拉丁字母、数字和短横线。',
        'slug_taken' => '此代码已被使用。',
        'css_too_long' => 'CSS 过长。',
        'css_empty' => '检查后 CSS 已无剩余内容。请检查选择器和属性。',
        'look_not_built' => '样式未生成。请重新选择外观或刷新页面。',
        'font_invalid' => '未知字体。',
    ],
];
