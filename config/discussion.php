<?php

return [
    // Off = no thread is shown or written anywhere.
    'enabled' => true,
    // Longest comment, in characters.
    'max_length' => 4000,
    // Minutes an author may edit a comment; 0 forbids editing.
    'edit_window_minutes' => 15,
    // 1 = replies in one level, 0 = no replies.
    'reply_depth' => 1,
    'per_page' => 20,
    'rate_per_minute' => 10,
    'emoji' => [
        // How every emoji of reactions and comments is drawn: fluent, noto, twemoji or system (the visitor's font).
        'set' => 'fluent',
        // Noto only: hover = plays under the pointer, once = plays once when it comes into view, off = still.
        'animation' => 'hover',
    ],
    'reactions' => [
        // Off = no reaction row anywhere.
        'enabled' => true,
        // The quick reactions: comments and a commentable type that declared no set. A key of the
        // catalog below, an emoji as Reactions::emojiKey() writes it (`u1f602`) or a sticker (`sticker_12`).
        'default' => ['like', 'heart', 'fire', 'laugh', 'sad'],
        // On = besides the quick ones, any emoji of the set; a module's set of its own keys stays closed.
        'free' => true,
        // On = stickers the user may use are reactions too (with `free`).
        'stickers' => true,
        // Rows set by the admin per type: type, enabled, keys (emoji typed as they are), exclusive.
        'types' => [],
        // type => true: a new reaction of a user replaces their previous one (older form of `types.*.exclusive`).
        'exclusive' => [],
        // How a key looks; a module adds its own with Reactions::describe().
        'catalog' => [
            'like' => ['icon' => 'sl.linear.like', 'label' => 'discussion.reaction.like', 'emoji' => '👍'],
            'heart' => ['icon' => 'sl.linear.heart', 'label' => 'discussion.reaction.heart', 'emoji' => '❤️'],
            'fire' => ['icon' => 'sl.linear.fire', 'label' => 'discussion.reaction.fire', 'emoji' => '🔥'],
            'laugh' => ['icon' => 'sl.linear.smile-circle', 'label' => 'discussion.reaction.laugh', 'emoji' => '😂'],
            'sad' => ['icon' => 'sl.linear.sad-circle', 'label' => 'discussion.reaction.sad', 'emoji' => '😢'],
        ],
    ],
    'editor' => [
        // Pictures in texts of the kit editor (button, paste, drop).
        'uploads' => true,
        'upload_max_mb' => 4,
        'uploads_per_hour' => 30,
        // A picture no text of its place references any more is deleted after this many hours (time to finish writing).
        'orphan_hours' => 48,
        // The emoji button of the comment editor.
        'emoji' => true,
        // Stickers in comments: the editor's button and the server's check.
        'stickers' => true,
    ],
];
