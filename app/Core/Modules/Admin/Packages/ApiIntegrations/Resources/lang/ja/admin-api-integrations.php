<?php

return [
    'buttons' => [
        'edit' => '編集',
        'delete' => '削除',
    ],
    'messages' => [
        'nothing_selected' => '何も選択されていません',
    ],
    'oauth' => [
        'title' => [
            'list' => 'OAuthアプリケーション',
            'description' => 'プレイヤーがこのサイトのアカウントでサインインできる他のサイトやアプリです。',
            'create' => 'アプリケーションを登録',
            'edit' => 'アプリケーションを編集',
        ],
        'empty' => 'OAuthアプリケーションはまだありません',
        'empty_hint' => 'アプリを登録すると、他のサイトやボットがプレイヤーをこのサイトのアカウントでサインインさせられます。',
        'buttons' => [
            'add' => 'アプリケーションを登録',
            'regenerate' => 'シークレットを再発行',
        ],
        'confirms' => [
            'regenerate' => 'このアプリケーションのシークレットを再発行しますか？古いシークレットはすぐに使えなくなります。',
            'delete' => 'このアプリケーションを削除しますか？プレイヤーはこのアプリを通じてサインインできなくなります。',
        ],
        'stats' => [
            'total' => 'アプリケーション',
            'confidential' => 'サーバーアプリ',
            'public' => 'ブラウザ・モバイルアプリ',
        ],
        'type' => [
            'confidential' => 'サーバーアプリ',
            'public' => 'ブラウザまたはモバイルアプリ',
        ],
        'grants' => [
            'authorization_code' => 'プレイヤーをサインインさせる',
            'refresh_token' => 'サインイン状態を維持する',
            'client_credentials' => 'プレイヤーなしで単独で動作する',
        ],
        'scopes' => [
            'openid' => 'サインインしたプレイヤーを識別する',
            'profile' => '名前とアバターを表示する',
            'email' => 'メールアドレスを表示する',
        ],
        'fields' => [
            'name' => [
                'label' => 'アプリケーション名',
                'placeholder' => 'クランサイト',
                'help' => 'アプリがサインインを求める際に、プレイヤーにこの名前が表示されます。',
            ],
            'client_id' => [
                'label' => 'アプリケーションID',
            ],
            'type' => [
                'label' => '種類',
            ],
            'scopes' => [
                'label' => 'アプリがアクセスできるもの',
                'help' => 'プレイヤーはサインイン時にこのリストを確認し、同意します。',
            ],
            'grants' => [
                'label' => 'アプリがサインインでできること',
                'help' => 'アプリの開発者から依頼された場合のみ変更してください。プレイヤーなしでの動作はサーバーアプリ専用です。',
            ],
            'redirect_uris' => [
                'label' => 'リターンアドレス',
                'help' => 'プレイヤーがサインイン後に移動する先です。アプリの開発者から受け取ってください。アドレスを入力してEnterを押してください。それ以外のアドレスへのサインインは拒否されます。',
            ],
            'confidential' => [
                'label' => 'アプリケーションの種類',
                'server' => 'サーバー上のサイトまたはボット',
                'public' => 'ブラウザまたはモバイルアプリ',
                'help' => 'サーバー上のサイトやボットにはシークレットパスワードが発行され、保存後に一度だけ表示されます。ブラウザやモバイルアプリはシークレットを保持できないため、発行されません。',
            ],
            'created_at' => [
                'label' => '作成日',
            ],
        ],
        'messages' => [
            'redirect_required' => 'https:// で始まるリターンアドレスを1つ以上追加してください。',
            'created' => 'アプリケーションを登録しました。シークレットは一度しか表示されないので、今すぐコピーしてください。',
            'created_public' => 'アプリケーションを登録しました。',
            'updated' => 'アプリケーションを更新しました。',
            'deleted' => 'アプリケーションを削除しました。',
            'not_found' => 'アプリケーションが見つかりません。',
            'secret_rotated' => 'シークレットを再発行しました。一度しか表示されないので、今すぐコピーしてください。',
            'public_no_secret' => 'ブラウザ・モバイルアプリには再発行するシークレットがありません。',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhook',
            'description' => 'このサイトで何かが起きたとき（支払い、新規プレイヤーなど）、他のサービスに通知して反応させられます。Discordへの投稿や報酬の付与などが可能です。',
            'create' => 'Webhookを追加',
            'edit' => 'Webhookを編集',
        ],
        'empty' => 'Webhookはまだありません',
        'empty_hint' => 'アドレスを追加し、通知するイベントを選択してください。',
        'buttons' => [
            'add' => 'Webhookを追加',
            'pause' => '一時停止',
            'resume' => '再開',
        ],
        'alerts' => [
            'stopped' => '失敗によりWebhookが停止しました',
            'stopped_text' => 'このアドレスで:count回連続して失敗したため、サイトはこのアドレスへの送信を停止しました。アドレスを確認してWebhookを再開してください。',
            'queue_off' => 'Webhookが送信されていません',
            'queue_off_text' => 'タスクキューが動作していないため、イベントが溜まっています。診断でスケジューラを確認してください。',
            'queue_check' => 'スケジューラを開く',
        ],
        'confirms' => [
            'delete' => 'このWebhookを削除しますか？削除するとすぐにイベントの受信が停止します。',
        ],
        'stats' => [
            'total' => 'アドレス',
            'active' => '有効',
            'paused' => '一時停止中',
        ],
        'status' => [
            'active' => '有効',
            'paused' => '一時停止中',
        ],
        'events' => [
            'all' => 'すべてのイベント（今後発生するものも含む）',
            'user_registered' => '新しいプレイヤーが登録された',
            'user_updated' => 'プレイヤーがプロフィールを変更した',
            'payment_completed' => '支払いが完了した',
            'payment_refunded' => '支払いが全額または一部返金された',
            'payment_dispute_opened' => '支払者が銀行に支払いの異議を申し立てた',
            'payment_dispute_resolved' => '支払いの異議が解決された',
            'moderation_item_arrived' => 'モデレーションキューに新しい記録が届いた',
            'comment_published' => 'コメントが全員に表示されるようになった',
            'player_linked' => 'ゲームアカウントがサイトアカウントに連携された',
            'player_unlinked' => 'ゲームアカウントがサイトアカウントから連携解除された',
            'purchase_completed' => 'サイト残高で購入があった',
            'purchase_refunded' => '残高購入の代金が返金された',
        ],
        'formats' => [
            'json' => '自分のサービス',
            'discord' => 'Discordチャンネル',
        ],
        'fields' => [
            'url' => [
                'label' => 'アドレス',
                'help_json' => 'サービスのhttps://アドレスです。サイトはイベントの詳細をJSONでそこに送信します。保存後、シークレットキーが一度だけ発行されます。サービスはこれを使って、メッセージが本当にこのサイトから来たものか確認します。',
                'help_discord' => 'Discordでコピーします：チャンネル設定 → 連携 → Webhook。サイトはそのチャンネルに完成したメッセージを投稿します。',
            ],
            'format' => [
                'label' => '通知先',
            ],
            'events' => [
                'label' => 'イベント',
                'help' => 'このアドレスに通知する内容です。',
            ],
            'active' => [
                'label' => '有効',
                'help' => 'オフにすると、Webhookを削除せずにしばらく通知を停止できます。',
            ],
            'failures' => [
                'label' => '失敗',
            ],
            'last_status' => [
                'label' => '最終ステータス',
            ],
            'created_at' => [
                'label' => '作成日',
            ],
        ],
        'messages' => [
            'discord_url' => 'DiscordのWebhookアドレスはhttps://discord.com/api/webhooks/… の形式です。チャンネル設定からコピーしてください：連携 → Webhook。',
            'created_unsigned' => 'Webhookを追加しました。',
            'events_required' => 'イベントを1つ以上選択してください。',
            'created' => 'Webhookを追加しました。シークレットキーは一度しか表示されないので、今すぐコピーしてください。',
            'updated' => 'Webhookを更新しました。',
            'deleted' => 'Webhookを削除しました。',
            'not_found' => 'Webhookが見つかりません。',
            'resumed' => 'Webhookを再開しました。',
            'paused' => 'Webhookを一時停止しました。',
        ],
    ],
];
