<?php

return [
    'errors' => [
        'purchases_blocked' => '此账户的购买已被阻止，因为有一笔付款被退款。请充值至非负余额或联系管理员。',
        'transfer_disabled' => '余额转账已关闭。',
        'transfer_self' => '你不能向自己转账。',
        'transfer_min' => '最低转账金额为 :min。',
        'transfer_max' => '最高转账金额为 :max。',
        'transfer_daily' => '已达到 24 小时转账限额。仍可转账：:left。',
        'insufficient' => '余额不足。',
        'code_2fa' => '两步验证码错误。',
        'amount_invalid' => '请输入转账金额。',
        'recipient_not_found' => '未找到收款人。',
        'too_many' => '尝试次数过多。请等待一分钟。',
    ],
    'history' => [
        'chargeback' => '账单 :tx 的拒付',
        'refund' => '账单 :tx 的退款',
        'dispute_won' => '账单 :tx 的争议已胜诉，金额已退回',
        'transfer_out' => '转账给 :name',
        'transfer_in' => '来自 :name 的转账',
    ],
    'chargeback' => [
        'admin_opened' => '银行对付款 :tx 发起了争议。尚未扣款（若开启开户即扣款，则为 :amount）。',
        'admin_won' => '付款 :tx 的争议已胜诉。已退回 :amount，购买限制已解除。',
        'admin_title' => '拒付：:name',
        'admin_blocked' => '付款 :tx 已退款，已扣除 :amount。余额变为负数，因此在结清之前购买已被阻止。',
        'admin_recorded' => '付款 :tx 已退款，已扣除 :amount。余额保持非负，因此购买未被阻止。',
        'ban_reason' => '付款拒付 :tx',
    ],
    'transfer' => [
        'title' => '转账余额',
        'button' => '转账',
        'menu_item' => '转账余额',
        'recipient' => '收款人',
        'recipient_placeholder' => '登录名、ID 或个人资料链接',
        'amount' => '金额',
        'code' => '2FA 应用验证码',
        'fee_hint' => '将在金额之外收取 :percent% 的手续费。',
        'submit' => '转账',
        'success' => '已向 :name 发送 :amount。',
    ],
];
