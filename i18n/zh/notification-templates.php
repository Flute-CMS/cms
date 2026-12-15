<?php

return [
    'vars' => [
        'account' => '账户',
        'name' => '用户名',
        'ip' => 'IP 地址',
        'device' => '设备 / 浏览器',
        'time' => '日期和时间',
        'amount' => '金额',
        'balance' => '当前余额',
        'sender' => '发送者',
        'gateway' => '支付方式',
        'transaction_id' => '交易 ID',
        'item' => '角色或物品',
        'date' => '到期日期',
        'url' => '链接',
    ],
    'welcome' => [
        'label' => '注册后的欢迎',
        'title' => '欢迎，{name}！',
        'content' => '感谢注册，欢迎加入！',
    ],
    'new_device_login' => [
        'title' => '新设备登录',
        'content' => '检测到新设备登录：{device}（IP：{ip}），时间：{time}。如果这不是你本人操作，请立即修改密码。',
    ],
    'password_changed' => [
        'title' => '密码已修改',
        'content' => '你的密码已于 {time} 修改。如果这不是你本人操作，请立即联系客服。',
    ],
    'owner_recovered' => [
        'title' => '所有者访问权限已恢复',
        'content' => '{account} 的密码已于 {time} 通过服务器文件检查修改，来源 IP：{ip}。如果这不是你本人操作，请修改密码，并检查谁可以编辑网站文件。',
    ],
    'payment_success' => [
        'title' => '支付成功',
        'content' => '你通过 {gateway} 支付的 {amount} 已处理完成。交易号：{transaction_id}。',
        'view_history' => '支付记录',
    ],
    'balance_topup' => [
        'title' => '余额已充值',
        'content' => '你的余额已充值 {amount}。当前余额：{balance}。',
    ],
    'payment_refunded' => [
        'label' => '发票退款',
        'title' => '账单 {transaction_id} 的退款',
        'content' => '支付 {transaction_id} 已退款（{amount}），相应入账金额已从你的余额中扣除。',
    ],
    'purchases_unblocked' => [
        'title' => '购买功能已恢复',
        'content' => '退款已结清，购买限制已解除。',
    ],
    'balance_transfer_received' => [
        'title' => '收到转账',
        'content' => '{sender} 向你转账 {amount}。',
    ],
    'invoice_created' => [
        'title' => '账单已创建',
        'content' => '已通过 {gateway} 创建 {amount} 的账单。完成支付即可为余额充值。',
        'pay_now' => '立即支付',
    ],
    'email_verified' => [
        'title' => '邮箱已确认',
        'content' => '你的邮箱地址已验证，所有功能现已可用。',
    ],
    'grant_expiring' => [
        'label' => '购买即将过期',
        'title' => '即将到期：{item}',
        'content' => '「{item}」有效期至 {date}。请续费以保留访问权限。',
    ],
    'grant_expired' => [
        'label' => '购买已过期',
        'title' => '已过期：{item}',
        'content' => '「{item}」已于 {date} 过期，并已从你的账户中移除。',
    ],
    'data_export_ready' => [
        'title' => '你的数据已准备好',
        'content' => '你的数据压缩包已准备好。只要保持登录此账户，链接即可使用。',
        'download' => '下载压缩包',
    ],
    'email' => [
        'footer' => '你收到这封邮件是因为你在 {site_name} 拥有账户。管理通知：{unsubscribe_url}',
    ],
];
