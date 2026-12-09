<?php

return [
    'buttons' => [
        'edit' => '编辑',
        'delete' => '删除',
    ],
    'messages' => [
        'nothing_selected' => '未选择任何项目',
    ],
    'oauth' => [
        'title' => [
            'list' => 'OAuth 应用',
            'description' => '其他网站和应用，玩家可以使用本站账号登录。',
            'create' => '注册应用',
            'edit' => '编辑应用',
        ],
        'empty' => '暂无 OAuth 应用',
        'empty_hint' => '注册一个应用，让其他网站或机器人使用玩家在本站的账号登录。',
        'buttons' => [
            'add' => '注册应用',
            'regenerate' => '更换密钥',
        ],
        'confirms' => [
            'regenerate' => '要更换此应用的密钥吗？旧密钥将立即失效。',
            'delete' => '要删除此应用吗？玩家将无法再通过它登录。',
        ],
        'reveal' => [
            'title' => '立即复制应用密钥',
            'text' => '“:name”（ID :client_id）的密钥仅显示一次。如果丢失，只能重新签发。',
        ],
        'stats' => [
            'total' => '应用',
            'confidential' => '服务器应用',
            'public' => '浏览器和移动应用',
        ],
        'type' => [
            'confidential' => '服务器应用',
            'public' => '浏览器或移动应用',
        ],
        'grants' => [
            'authorization_code' => '让玩家登录',
            'refresh_token' => '保持玩家登录状态',
            'client_credentials' => '独立运行，无需玩家',
        ],
        'scopes' => [
            'openid' => '获知登录者身份',
            'profile' => '查看名称和头像',
            'email' => '查看电子邮件地址',
        ],
        'fields' => [
            'name' => [
                'label' => '应用名称',
                'placeholder' => '战队网站',
                'help' => '当应用请求玩家登录时，玩家会看到此名称。',
            ],
            'client_id' => [
                'label' => '应用 ID',
            ],
            'type' => [
                'label' => '类型',
            ],
            'scopes' => [
                'label' => '应用可访问的内容',
                'help' => '玩家登录时会看到此列表并同意。',
            ],
            'grants' => [
                'label' => '应用可通过登录执行的操作',
                'help' => '仅在应用开发者要求时更改。无需玩家运行仅适用于服务器应用。',
            ],
            'redirect_uris' => [
                'label' => '返回地址',
                'help' => '玩家登录后跳转到的地址。由应用开发者提供。输入地址后按 Enter；登录到其他任何地址都会被拒绝。',
            ],
            'confidential' => [
                'label' => '应用类型',
                'server' => '服务器上的网站或机器人',
                'public' => '浏览器或移动应用',
                'help' => '服务器上的网站或机器人会获得一个密钥密码，保存后仅显示一次。浏览器或移动应用无法保管密钥，因此不会获得。',
            ],
            'created_at' => [
                'label' => '创建时间',
            ],
        ],
        'messages' => [
            'redirect_required' => '请至少添加一个以 https:// 开头的返回地址。',
            'created' => '应用已注册。请立即复制密钥，它仅显示一次。',
            'created_public' => '应用已注册。',
            'updated' => '应用已更新。',
            'deleted' => '应用已删除。',
            'not_found' => '未找到应用。',
            'secret_rotated' => '密钥已更换。请立即复制，它仅显示一次。',
            'public_no_secret' => '浏览器和移动应用没有可更换的密钥。',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhook',
            'description' => '当本站发生事件（如付款、新玩家加入）时，会通知其他服务，以便其做出响应：发布到 Discord、发放奖励。',
            'create' => '添加 Webhook',
            'edit' => '编辑 Webhook',
        ],
        'empty' => '暂无 Webhook',
        'empty_hint' => '添加地址并选择要向其报告的事件。',
        'buttons' => [
            'add' => '添加 Webhook',
            'test' => '发送测试',
            'pause' => '暂停',
            'resume' => '恢复',
            'rotate' => '更换签名密钥',
        ],
        'alerts' => [
            'stopped' => 'Webhook 因失败而停止',
            'stopped_text' => '该地址连续失败 :count 次，因此本站已停止向其发送。请检查地址并恢复 Webhook。',
            'queue_off' => 'Webhook 未发出',
            'queue_off_text' => '任务队列没有运行，事件正在堆积。请在诊断中检查调度器。',
            'queue_check' => '打开调度器',
        ],
        'confirms' => [
            'delete' => '删除此 Webhook？删除后将立即停止接收事件。',
            'rotate' => '要更换签名密钥吗？旧密钥会立即失效，请及时更新你的服务。',
        ],
        'reveal' => [
            'title' => '立即复制签名密钥',
            'text' => ':url 的密钥仅显示一次。你的服务用它验证请求是否来自本站。',
        ],
        'stats' => [
            'total' => '地址',
            'active' => '启用',
            'paused' => '已暂停',
        ],
        'status' => [
            'active' => '启用',
            'paused' => '已暂停',
            'failing' => '失败中',
            'failing_hint' => '连续投递失败次数：:count。一次成功即会重置计数。',
        ],
        'groups' => [
            'everything' => '全部动态',
            'players' => '玩家',
            'payments' => '支付与购买',
            'moderation' => '审核与评论',
        ],
        'failures_count' => ':count 次失败',
        'http' => [
            'no_response' => '无响应',
            '2xx' => '已接受',
            '3xx' => '发生重定向，Webhook 不会跟随',
            '4xx' => '地址拒绝了请求',
            '5xx' => '接收方出错',
            401 => '需要授权',
            403 => '访问被拒绝',
            404 => '地址未找到，请检查 URL',
            405 => '该地址拒绝此类请求，请检查 URL',
            410 => '地址已移除',
            413 => '消息过大',
            429 => '请求过多',
        ],
        'http_short' => [
            'ok' => '已接受',
            'redirect' => '重定向',
            'rejected' => '被拒绝',
            'server_error' => '服务器错误',
            'no_response' => '无响应',
        ],
        'events' => [
            'all' => '所有事件，包括未来的事件',
            'webhook_test' => 'Webhook 测试',
            'user_registered' => '有新玩家注册',
            'user_updated' => '玩家更改了个人资料',
            'payment_completed' => '一笔付款已完成',
            'payment_refunded' => '一笔付款已退款，全额或部分',
            'payment_dispute_opened' => '付款方向银行发起了付款争议',
            'payment_dispute_resolved' => '付款争议已解决',
            'moderation_item_arrived' => '审核队列中出现了新记录',
            'comment_published' => '一条评论已对所有人可见',
            'player_linked' => '游戏账号已关联到站点账号',
            'player_unlinked' => '游戏账号已从站点账号解除关联',
            'purchase_completed' => '有人购买了站点余额',
            'purchase_refunded' => '余额购买的资金已退回',
        ],
        'formats' => [
            'json' => '我自己的服务',
            'discord' => 'Discord 频道',
        ],
        'fields' => [
            'url' => [
                'label' => '地址',
                'help_json' => '你服务的 https:// 地址。站点会将事件详情以 JSON 形式发送到该地址。保存后你会获得一次性的密钥：你的服务用它来验证消息确实来自本站点。',
                'help_json_edit' => '事件会以 JSON 格式发送到这里。签名密钥在创建 Webhook 时显示过一次；可在行菜单中通过“更换签名密钥”重新签发。',
                'help_discord' => '在 Discord 中复制：频道设置 → 集成 → Webhooks。站点会向该频道发送现成的消息。',
            ],
            'format' => [
                'label' => '上报到哪里',
            ],
            'events' => [
                'label' => '事件',
                'help' => '向此地址上报哪些内容。',
            ],
            'active' => [
                'label' => '启用',
                'help' => '关闭可暂时停止上报，而无需删除 Webhook。',
            ],
            'state' => [
                'label' => '状态',
            ],
            'failures' => [
                'label' => '失败次数',
            ],
            'last_status' => [
                'label' => '最后状态',
            ],
            'created_at' => [
                'label' => '创建时间',
            ],
        ],
        'messages' => [
            'url_private' => '地址必须可从互联网访问。本地或不存在的地址无法使用。',
            'url_https' => '请输入以 https:// 开头的完整地址',
            'discord_url' => 'Discord Webhook 地址形如 https://discord.com/api/webhooks/… 请从频道设置中复制：集成 → Webhooks。',
            'created_unsigned' => 'Webhook 已添加。',
            'events_required' => '请至少选择一个事件。',
            'created' => 'Webhook 已添加。请立即复制密钥，它只显示一次。',
            'updated' => 'Webhook 已更新。',
            'secret_rotated' => '签名密钥已更换。请立即复制，它仅显示一次。',
            'deleted' => 'Webhook 已删除。',
            'not_found' => '未找到 Webhook。',
            'resumed' => 'Webhook 已恢复。',
            'paused' => 'Webhook 已暂停。',
            'test_ok' => '测试事件已送达，地址返回 :status。',
            'test_failed' => '测试事件未能送达：:reason',
        ],
    ],
];
