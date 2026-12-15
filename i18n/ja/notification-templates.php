<?php

return [
    'vars' => [
        'account' => 'アカウント',
        'name' => 'ユーザー名',
        'ip' => 'IPアドレス',
        'device' => 'デバイス / ブラウザ',
        'time' => '日時',
        'amount' => '金額',
        'balance' => '現在の残高',
        'sender' => '送信者',
        'gateway' => '支払い方法',
        'transaction_id' => '取引ID',
        'item' => 'ロールまたはアイテム',
        'date' => '有効期限',
        'url' => 'リンク',
    ],
    'welcome' => [
        'label' => 'サインアップ後のウェルカム',
        'title' => 'ようこそ、{name}さん！',
        'content' => 'ご登録ありがとうございます。ようこそ！',
    ],
    'new_device_login' => [
        'title' => '新しいデバイスからのサインイン',
        'content' => '新しいデバイスからのサインインを検出しました：{device}（IP: {ip}）、{time}。心当たりがない場合は、すぐにパスワードを変更してください。',
    ],
    'password_changed' => [
        'title' => 'パスワード変更',
        'content' => '{time}にパスワードが変更されました。心当たりがない場合は、すぐにサポートまでご連絡ください。',
    ],
    'owner_recovered' => [
        'title' => '所有者アクセスが復旧されました',
        'content' => '{time}に、サーバー上のファイル確認によって{account}のパスワードが変更されました（{ip}から）。心当たりがない場合は、パスワードを変更し、サイトのファイルを編集できる人を確認してください。',
    ],
    'payment_success' => [
        'title' => '支払い完了',
        'content' => '{gateway}経由の{amount}のお支払いが処理されました。取引ID: {transaction_id}。',
        'view_history' => '支払い履歴',
    ],
    'balance_topup' => [
        'title' => '残高チャージ完了',
        'content' => '残高に{amount}がチャージされました。現在の残高: {balance}。',
    ],
    'payment_refunded' => [
        'label' => '請求書の返金',
        'title' => '請求書{transaction_id}の返金',
        'content' => '支払い{transaction_id}が返金されました（{amount}）。付与された分は残高から差し引かれました。',
    ],
    'purchases_unblocked' => [
        'title' => '購入が再び利用可能になりました',
        'content' => '返金された支払いの精算が完了したため、購入制限が解除されました。',
    ],
    'balance_transfer_received' => [
        'title' => '送金を受け取りました',
        'content' => '{sender}さんから{amount}が送金されました。',
    ],
    'invoice_created' => [
        'title' => '請求書を作成しました',
        'content' => '{gateway}経由で{amount}の請求書が作成されました。支払いを完了して残高をチャージしてください。',
        'pay_now' => '今すぐ支払う',
    ],
    'email_verified' => [
        'title' => 'メールアドレス確認完了',
        'content' => 'メールアドレスが確認されました。すべての機能が利用可能になりました。',
    ],
    'grant_expiring' => [
        'label' => '購入がまもなく期限切れになります',
        'title' => 'まもなく期限切れ: {item}',
        'content' => '「{item}」は{date}まで有効です。アクセスを維持するには更新してください。',
    ],
    'grant_expired' => [
        'label' => '購入の有効期限が切れました',
        'title' => '期限切れ: {item}',
        'content' => '「{item}」は{date}に期限切れとなり、アカウントから削除されました。',
    ],
    'data_export_ready' => [
        'title' => 'データの準備ができました',
        'content' => 'あなたのデータのアーカイブが準備できました。リンクはこのアカウントにサインインしている間有効です。',
        'download' => 'アーカイブをダウンロード',
    ],
    'email' => [
        'footer' => 'このメールは{site_name}にアカウントをお持ちの方にお送りしています。通知の管理: {unsubscribe_url}',
    ],
];
