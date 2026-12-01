<?php

return [
    'errors' => [
        'purchases_blocked' => '支払いが返金されたため、このアカウントでの購入はブロックされています。残高をマイナスにならないようにチャージするか、管理者に連絡してください。',
        'transfer_disabled' => '残高の送金は無効になっています。',
        'transfer_self' => '自分自身に残高を送金することはできません。',
        'transfer_min' => '最小送金額は :min です。',
        'transfer_max' => '最大送金額は :max です。',
        'transfer_daily' => '24時間の送金上限に達しました。残り送金可能額: :left。',
        'insufficient' => '残高が不足しています。',
        'code_2fa' => '二要素認証コードが正しくありません。',
        'amount_invalid' => '送金額を入力してください。',
        'recipient_not_found' => '受取人が見つかりません。',
        'too_many' => '試行回数が多すぎます。1分ほどお待ちください。',
    ],
    'history' => [
        'chargeback' => '請求書 :tx のチャージバック',
        'refund' => '請求書 :tx の返金',
        'dispute_won' => '請求書 :tx の異議申し立てに勝訴、金額が返還されました',
        'transfer_out' => ':name への送金',
        'transfer_in' => ':name からの送金',
    ],
    'chargeback' => [
        'admin_opened' => '銀行が支払い :tx に対して異議申し立てを開始しました。まだ引き落としはありません（オープン時引き落としが有効な場合は :amount）。',
        'admin_won' => '支払い :tx の異議申し立てに勝訴しました。:amount が返還され、購入のブロックが解除されました。',
        'admin_title' => 'チャージバック: :name',
        'admin_blocked' => '支払い :tx が返金され、:amount が引き落とされました。残高がマイナスになったため、精算されるまで購入がブロックされます。',
        'admin_recorded' => '支払い :tx が返金され、:amount が引き落とされました。残高はマイナスにならなかったため、購入はブロックされませんでした。',
        'ban_reason' => '支払いのチャージバック :tx',
    ],
    'transfer' => [
        'title' => '残高を送金',
        'button' => '送金',
        'menu_item' => '残高を送金',
        'recipient' => '受取人',
        'recipient_placeholder' => 'ログイン名、ID またはプロフィールリンク',
        'amount' => '金額',
        'code' => '2FA アプリのコード',
        'fee_hint' => '送金額に加えて :percent% の手数料がかかります。',
        'submit' => '送金',
        'success' => ':name に :amount を送金しました。',
    ],
];
