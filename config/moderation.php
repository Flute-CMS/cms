<?php

return [
    // A record taken by a moderator is free again after this many minutes without a look at it.
    'claim_ttl_minutes' => 30,
    // How often an open moderation page asks for fresh counters, in seconds; 0 turns it off.
    'poll_seconds' => 45,
    // A reported object not decided within this many hours is marked overdue.
    'report_due_hours' => 24,
    // Off = nobody is offered the "Report" button.
    'reports_enabled' => true,
    // Different people reporting one object before the staff is told it is urgent.
    'report_urgent_reporters' => 3,
    // Texts a user may store in one write scope per minute (ContentGate); 0 = no limit.
    'rate_per_minute' => 10,
    // Word lists of ContentGate, one per line or comma; a trailing * also catches longer words.
    // block refuses the text, mask stars the word out, review stores the text held for a moderator.
    'filter_block' => '',
    'filter_mask' => '',
    'filter_review' => '',
];
