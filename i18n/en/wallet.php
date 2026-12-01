<?php

return [
    'errors' => [
        'purchases_blocked' => 'Purchases on this account are blocked because a payment was refunded. Top up to a non-negative balance or contact the administration.',
        'transfer_disabled' => 'Balance transfers are turned off.',
        'transfer_self' => 'You cannot transfer balance to yourself.',
        'transfer_min' => 'The minimum transfer is :min.',
        'transfer_max' => 'The maximum transfer is :max.',
        'transfer_daily' => 'The 24-hour transfer limit is reached. Still available: :left.',
        'insufficient' => 'Not enough balance.',
        'code_2fa' => 'Wrong two-factor code.',
        'amount_invalid' => 'Enter the amount to transfer.',
        'recipient_not_found' => 'Recipient not found.',
        'too_many' => 'Too many attempts. Wait a minute.',
    ],
    'history' => [
        'chargeback' => 'Chargeback of invoice :tx',
        'refund' => 'Refund of invoice :tx',
        'dispute_won' => 'Dispute on invoice :tx won, amount returned',
        'transfer_out' => 'Transfer to :name',
        'transfer_in' => 'Transfer from :name',
    ],
    'chargeback' => [
        'admin_opened' => 'The bank opened a dispute on payment :tx. Nothing debited yet (or :amount, if debit-on-open is on).',
        'admin_won' => 'Dispute on payment :tx won. :amount returned, purchase block lifted.',
        'admin_title' => 'Chargeback: :name',
        'admin_blocked' => 'Payment :tx was refunded, :amount debited. The balance went negative, so purchases are blocked until it is settled.',
        'admin_recorded' => 'Payment :tx was refunded, :amount debited. The balance stayed non-negative, so purchases were not blocked.',
        'ban_reason' => 'Payment chargeback :tx',
    ],
    'transfer' => [
        'title' => 'Transfer balance',
        'button' => 'Transfer',
        'menu_item' => 'Transfer balance',
        'recipient' => 'Recipient',
        'recipient_placeholder' => 'Login, ID or profile link',
        'amount' => 'Amount',
        'code' => '2FA app code',
        'fee_hint' => 'A :percent% fee is charged on top of the amount.',
        'submit' => 'Transfer',
        'success' => 'Sent :amount to :name.',
    ],
];
