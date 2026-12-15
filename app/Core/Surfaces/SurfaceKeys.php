<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces;

/**
 * Registry keys for surfaces: extension points the core renders and modules fill; modules never reference each other.
 */
final class SurfaceKeys
{
    public const ADMIN_NAV = 'flute.admin.nav';
    public const ADMIN_WIDGET = 'flute.admin.widget';
    public const ADMIN_SETTINGS = 'flute.admin.settings';
    public const ADMIN_JOURNAL = 'flute.admin.journal';

    public const PLAYER_TAB = 'flute.player.tab';
    public const PLAYER_QUICK_ACTION = 'flute.player.quick_action';
    public const PLAYER_BADGE = 'flute.player.badge';
    public const PLAYER_HISTORY = 'flute.player.history';
    public const PLAYER_IDENTITY_RESOLVER = 'flute.player.identity_resolver';
    public const PLAYER_COLUMN = 'flute.player.column';
    public const PLAYER_CARD_LINE = 'flute.player.card_line';
    public const PLAYER_PANEL_SECTION = 'flute.player.panel_section';
    public const PLAYER_STANDING = 'flute.player.standing';
    public const PLAYER_RATING = 'flute.player.rating';
    public const PLAYER_UNSEEN_BLOCK = 'flute.player.unseen_block';

    public const SERVER_CONNECTION = 'flute.server.connection';
    public const SERVER_TAB = 'flute.server.tab';
    public const SERVER_QUICK_ACTION = 'flute.server.quick_action';
    public const SERVER_BADGE = 'flute.server.badge';

    public const GAME_ADAPTER = 'flute.game.adapter';
    public const PLUGIN_ECONOMY = 'flute.plugin.economy';
    public const GROUP_CARRIER = 'flute.group.carrier';
    public const SEARCH_PROVIDER = 'flute.search.provider';

    public const PAYMENT_RECIPIENT = 'flute.payment.recipient';
    public const PAYMENT_GATEWAY = 'flute.payment.gateway';
    public const WALLET_BALANCE = 'flute.payment.wallet_balance';

    public const USER_AVATAR = 'flute.user.avatar';
    public const USER_CARD_LINE = 'flute.user.card_line';
    public const USER_CARD_ACTION = 'flute.user.card_action';
    public const USER_MENU_ITEM = 'flute.user.menu_item';
    public const USER_NAME_DECORATION = 'flute.user.name_decoration';
    public const USER_SETTINGS_SECTION = 'flute.user.settings_section';

    public const HEADER_ITEM = 'flute.header.item';

    public const LINK_SYNC_CONTRIBUTOR = 'flute.link.sync';
    public const LINK_PROFILE_CONTRIBUTOR = 'flute.link.profile';
    public const LINK_MENU_CONTRIBUTOR = 'flute.link.menu';
    public const LINK_MERGE_PREVIEW = 'flute.link.merge_preview';

    public const STUDIO_COMPONENT_SOURCE = 'flute.studio.component_source';

    public const MODERATION_INBOX = 'flute.moderation.inbox';
    public const STAFF_ACTIVITY = 'flute.moderation.staff_activity';
    public const STAFF_LIST = 'flute.moderation.staff_list';
    public const STAFF_DESK_ACTION = 'flute.moderation.desk_action';
    public const STAFF_METRIC = 'flute.moderation.staff_metric';
    public const STAFF_WARNER = 'flute.moderation.staff_warner';

    public const PRIVACY_CONTRIBUTOR = 'flute.privacy.contributor';
    public const METRICS_CONTRIBUTOR = 'flute.metrics.contributor';
    public const HEALTH_PROBE = 'flute.health.probe';

    public const CALENDAR_SOURCE = 'flute.calendar.source';

    public const BOT_COMMAND = 'flute.bots.command';

    public const DEMO_DATA = 'flute.demo.data';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::ADMIN_NAV,
            self::ADMIN_WIDGET,
            self::ADMIN_SETTINGS,
            self::ADMIN_JOURNAL,
            self::PLAYER_TAB,
            self::PLAYER_QUICK_ACTION,
            self::PLAYER_BADGE,
            self::PLAYER_HISTORY,
            self::PLAYER_IDENTITY_RESOLVER,
            self::PLAYER_COLUMN,
            self::PLAYER_CARD_LINE,
            self::PLAYER_PANEL_SECTION,
            self::PLAYER_STANDING,
            self::PLAYER_RATING,
            self::PLAYER_UNSEEN_BLOCK,
            self::SERVER_CONNECTION,
            self::SERVER_TAB,
            self::SERVER_QUICK_ACTION,
            self::SERVER_BADGE,
            self::GAME_ADAPTER,
            self::PLUGIN_ECONOMY,
            self::GROUP_CARRIER,
            self::SEARCH_PROVIDER,
            self::PAYMENT_RECIPIENT,
            self::PAYMENT_GATEWAY,
            self::WALLET_BALANCE,
            self::USER_AVATAR,
            self::USER_CARD_LINE,
            self::USER_CARD_ACTION,
            self::USER_MENU_ITEM,
            self::USER_NAME_DECORATION,
            self::USER_SETTINGS_SECTION,
            self::HEADER_ITEM,
            self::LINK_SYNC_CONTRIBUTOR,
            self::LINK_PROFILE_CONTRIBUTOR,
            self::LINK_MENU_CONTRIBUTOR,
            self::LINK_MERGE_PREVIEW,
            self::STUDIO_COMPONENT_SOURCE,
            self::MODERATION_INBOX,
            self::STAFF_ACTIVITY,
            self::STAFF_LIST,
            self::STAFF_DESK_ACTION,
            self::STAFF_METRIC,
            self::STAFF_WARNER,
            self::PRIVACY_CONTRIBUTOR,
            self::METRICS_CONTRIBUTOR,
            self::HEALTH_PROBE,
            self::CALENDAR_SOURCE,
            self::BOT_COMMAND,
            self::DEMO_DATA,
        ];
    }
}
