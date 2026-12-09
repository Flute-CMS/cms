<?php

return [
    'vars' => [
        'account' => 'Account',
        'name' => 'User name',
        'ip' => 'IP address',
        'device' => 'Device / browser',
        'time' => 'Date and time',
        'amount' => 'Amount',
        'balance' => 'Current balance',
        'sender' => 'Sender',
        'gateway' => 'Payment method',
        'transaction_id' => 'Transaction ID',
        'item' => 'Role or item',
        'date' => 'Expiry date',
        'url' => 'Link',
    ],

    'welcome' => [
        'label' => 'Welcome after sign-up',
        'title' => 'Welcome, {name}!',
        'content' => 'Thanks for signing up. In your profile you can set an avatar and link a game account.',
    ],

    'new_device_login' => [
        'title' => 'New device sign-in',
        'content' => 'A sign-in from a new device was detected: {device} (IP: {ip}) at {time}. If this was not you, change your password immediately.',
    ],

    'password_changed' => [
        'title' => 'Password changed',
        'content' => 'Your password was changed at {time}. If you did not make this change, contact support immediately.',
    ],
    'owner_recovered' => [
        'title' => 'Owner access recovered',
        'content' => 'The password of {account} was changed through the server file check at {time} from {ip}. If this was not you, change the password and check who can edit the site\'s files.',
    ],

    'payment_success' => [
        'title' => 'Payment successful',
        'content' => 'Your payment of {amount} via {gateway} has been processed. Transaction: {transaction_id}.',
        'view_history' => 'Payment history',
    ],

    'balance_topup' => [
        'title' => 'Balance topped up',
        'content' => 'Your balance has been topped up by {amount}. Current balance: {balance}.',
    ],

    'payment_refunded' => [
        'label' => 'Invoice refund',
        'title' => 'Refund of invoice {transaction_id}',
        'content' => 'Payment {transaction_id} was refunded ({amount}). What it credited was taken off your balance.',
    ],

    'purchases_unblocked' => [
        'title' => 'Purchases are available again',
        'content' => 'The refunded payment is paid off, so the purchase block has been lifted.',
    ],

    'balance_transfer_received' => [
        'title' => 'Transfer received',
        'content' => '{sender} sent you {amount}.',
    ],

    'invoice_created' => [
        'title' => 'Invoice created',
        'content' => 'An invoice for {amount} has been created via {gateway}. Complete the payment to top up your balance.',
        'pay_now' => 'Pay now',
    ],

    'email_verified' => [
        'title' => 'Email confirmed',
        'content' => 'Your email address has been verified. All features are now available.',
    ],

    'grant_expiring' => [
        'label' => 'A purchase is about to expire',
        'title' => 'Expiring soon: {item}',
        'content' => '«{item}» is active until {date}. Renew it to keep access.',
    ],

    'grant_expired' => [
        'label' => 'A purchase has expired',
        'title' => 'Expired: {item}',
        'content' => '«{item}» expired on {date} and has been removed from your account.',
    ],

    'data_export_ready' => [
        'title' => 'Your data is ready',
        'content' => 'The archive with your data is ready. The link works while you are signed in to this account.',
        'download' => 'Download archive',
    ],

    'email' => [
        'footer' => 'You received this email because you have an account on {site_name}. Manage notifications: {unsubscribe_url}',
    ],
];
