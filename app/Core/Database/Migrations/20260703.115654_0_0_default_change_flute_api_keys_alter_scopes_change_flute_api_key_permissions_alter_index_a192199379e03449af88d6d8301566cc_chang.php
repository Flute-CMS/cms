<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault920d5490b1e9f5c83018d5293c671abd extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('api_keys')
        ->alterColumn('scopes', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('api_key_permissions')
        ->alterIndex(['apiKey_id', 'permission_id'], ['name' => 'a192199379e03449af88d6d8301566cc', 'unique' => false])
        ->update();
        $this->table('audit_logs')
        ->alterColumn('payload', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['actor_id'], ['name' => 'flute_audit_logs_index_actor_id_6a47a3861f57a', 'unique' => false])
        ->addForeignKey(['actor_id'], 'users', ['id'], [
            'name' => 'flute_audit_logs_foreign_actor_id_6a47a3861f582',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->update();
        $this->table('balance_histories')
        ->alterColumn('additional', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('builder_classes')
        ->alterColumn('tokens', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('builder_empty_state_dismissals')
        ->alterColumn('subject_kind', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
        $this->table('builder_form_definitions')
        ->alterColumn('form_key', 'string', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 255,
            'comment' => 'Stable identifier grouping submissions + the typed field schema.',
        ])
        ->alterColumn('fields', 'json', [
            'nullable' => true,
            'defaultValue' => null,
            'comment' => 'Typed field schema JSON: [{fieldId,name,label,type,required,options?,...}].',
        ])
        ->update();
        $this->table('builder_form_submissions')
        ->alterColumn('payload', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('builder_op_logs')
        ->alterColumn('op_id', 'string', [
            'nullable' => true,
            'defaultValue' => null,
            'length' => 64,
            'size' => 255,
            'comment' => '',
        ])
        ->alterColumn('position_str', 'string', [
            'nullable' => true,
            'defaultValue' => null,
            'length' => 32,
            'size' => 255,
            'comment' => '',
        ])
        ->update();
        $this->table('builder_pages')
        ->alterColumn('kind', 'string', ['nullable' => false, 'defaultValue' => 'PUBLIC', 'size' => 255, 'comment' => ''])
        ->update();
        $this->table('builder_page_revisions')
        ->dropColumn('op_log_summary')
        ->update();
        $this->table('builder_patterns')
        ->alterColumn('key', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->alterColumn('category', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->alterColumn('scope', 'string', ['nullable' => false, 'defaultValue' => 'global', 'size' => 255, 'comment' => ''])
        ->alterColumn('origin_module', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
        $this->table('builder_scheduled_publish')
        ->alterColumn('subject_type', 'string', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 255,
            'comment' => 'Builder subject kind — page today; layout/symbol reserved.',
        ])
        ->alterColumn('status', 'string', [
            'nullable' => false,
            'defaultValue' => 'pending',
            'size' => 255,
            'comment' => 'Closed status set — see BuilderScheduledPublish::STATUSES.',
        ])
        ->alterColumn('op_id', 'string', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 255,
            'comment' => 'Client-supplied idempotency token — replays return the existing row.',
        ])
        ->update();
        $this->table('builder_symbols')
        ->addColumn('params', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('description', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
        $this->table('builder_template_parts')
        ->alterColumn('area', 'string', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 255,
            'comment' => 'R-5 seam allowlist — sourced from BuilderArea::values().',
        ])
        ->alterColumn('scope', 'string', [
            'nullable' => false,
            'defaultValue' => 'global',
            'size' => 255,
            'comment' => 'Sharing scope — global (shared) | page (page-bound override).',
        ])
        ->update();
        $this->table('crash_occurrences')
        ->alterColumn('payload', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('currency_payment_gateways')
        ->alterIndex(['currency_id', 'paymentGateway_id'], ['name' => '760319621f86717dfa7a7c8e96687e49', 'unique' => false])
        ->update();
        $this->table('dead_letter_jobs')
        ->alterColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => true,
            'zerofill' => false,
            'comment' => '',
        ])
        ->alterColumn('payload', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('attempts', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('global_page_blocks')
        ->alterColumn('gridstack', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('settings', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('excluded_paths', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('conditions', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('global_page_block_permissions')
        ->alterIndex(['globalPageBlock_id', 'permission_id'], ['name' => 'd57cb0ef16f41cbd43bbb8cd94c0f41f', 'unique' => false])
        ->update();
        $this->table('pages')
        ->addColumn('visible_only_for_guests', 'boolean', [
            'nullable' => false,
            'defaultValue' => false,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('visible_only_for_logged_in', 'boolean', [
            'nullable' => false,
            'defaultValue' => false,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->dropColumn('gap')
        ->dropColumn('visibleOnlyForGuests')
        ->dropColumn('visibleOnlyForLoggedIn')
        ->update();
        $this->table('page_blocks')
        ->alterColumn('gridstack', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('settings', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('conditions', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('panel_connections')
        ->alterColumn('type', 'string', ['nullable' => false, 'defaultValue' => 'pterodactyl', 'size' => 255, 'comment' => ''])
        ->alterColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP', 'comment' => ''])
        ->update();
        $this->table('promo_codes')
        ->dropColumn('allowed_roles')
        ->update();
        $this->table('payment_invoices')
        ->alterColumn('additional', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('player_identities')
        ->alterColumn('meta', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addForeignKey(['player_id'], 'players', ['id'], [
            'name' => 'flute_player_identities_foreign_player_id_6a47a3861f8cc',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->update();
        $this->table('promo_code_roles')
        ->alterIndex(['promoCode_id', 'role_id'], [
            'name' => 'flute_promo_code_roles_index_promocode_id_role_id_68548f5d1b041',
            'unique' => false,
        ])
        ->update();
        $this->table('servers')
        ->alterColumn('panel_identifier', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
        $this->table('user_action_logs')
        ->alterColumn('data', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->dropColumn('details')
        ->dropColumn('url')
        ->dropColumn('action_date')
        ->update();
        $this->table('user_social_networks')
        ->alterColumn('additional', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('analytics_events')
        ->alterColumn('metadata', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('application_types')
        ->alterColumn('allowed_roles', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('moderator_roles', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('application_fields')
        ->alterColumn('options', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('validation', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('application_type_actions')
        ->alterColumn('config', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('chat_filter_rules')
        ->dropColumn('created_by_id')
        ->dropIndex(['created_by_id'])
        ->dropForeignKey(['created_by_id'])
        ->update();
        $this->table('clan_rewards')
        ->dropColumn('server_id')
        ->dropIndex(['server_id'])
        ->dropForeignKey(['server_id'])
        ->update();
        $this->table('demos')
        ->alterColumn('summary', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('parser_summary', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('parser_rounds', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('parser_timeline_index', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('parser_voice_index', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('demo_rounds')
        ->alterColumn('players_json', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('events_json', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('chat_json', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('gift_codes')
        ->alterColumn('allowed_server_ids', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('gift_code_activations')
        ->alterColumn('rewards_given', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('gift_code_rewards')
        ->alterColumn('driver_data', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('inventory_items')
        ->alterColumn('item_data', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('server_statuses')
        ->alterColumn('players_data', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('additional', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('news_articles')
        ->alterColumn('tags', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('reviews')
        ->dropColumn('dislikes')
        ->dropColumn('anonymous')
        ->update();
        $this->table('review_replies')
        ->dropColumn('user_id')
        ->update();
        $this->table('role_sync_rules')
        ->dropColumn('driver')
        ->dropColumn('params')
        ->dropColumn('action')
        ->dropColumn('remove_on_fail')
        ->dropColumn('server_id')
        ->dropIndex(['server_id'])
        ->dropIndex(['driver'])
        ->dropForeignKey(['server_id'])
        ->update();
        $this->table('rule_categories')
        ->dropColumn('description')
        ->dropColumn('icon')
        ->update();
        $this->table('categories')
        ->dropColumn('description')
        ->dropColumn('card_color')
        ->dropColumn('card_glow')
        ->dropColumn('card_glow_color')
        ->dropColumn('card_image_mode')
        ->update();
        $this->table('products')
        ->alterColumn('driver_config', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('times', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('server_assignments', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('descriptions', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('capabilities', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('server_discounts', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('time_badges', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('dynamic_pricing', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->dropColumn('image')
        ->dropColumn('card_color')
        ->dropColumn('card_glow')
        ->dropColumn('card_glow_color')
        ->dropColumn('card_image_mode')
        ->update();
        $this->table('product_drivers')
        ->alterColumn('driver_config', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('product_images')
        ->dropColumn('alt_text')
        ->update();
        $this->table('purchase_histories')
        ->alterColumn('product_options', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('driver_config', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('drivers_snapshot', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->dropColumn('discount_code')
        ->update();
        $this->table('shop_promo_code_usages')
        ->dropColumn('promoCode_id')
        ->dropIndex(['promoCode_id'])
        ->dropForeignKey(['promoCode_id'])
        ->update();
        $this->table('wiki_articles')
        ->alterColumn('tags', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('wiki_articles')
        ->alterColumn('tags', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('shop_promo_code_usages')
        ->addForeignKey(['promoCode_id'], 'shop_promo_codes', ['id'], [
            'name' => 'flute_shop_promo_code_usages_foreign_promocode_id_69db9144c6c96',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->addIndex(['promoCode_id'], [
            'name' => 'flute_shop_promo_code_usages_index_promocode_id_69db9144c6c91',
            'unique' => false,
        ])
        ->addColumn('promoCode_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('purchase_histories')
        ->addColumn('discount_code', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->alterColumn('product_options', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('driver_config', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('drivers_snapshot', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('product_images')
        ->addColumn('alt_text', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
        $this->table('product_drivers')
        ->alterColumn('driver_config', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('products')
        ->addColumn('image', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('card_color', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('card_glow', 'boolean', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('card_glow_color', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('card_image_mode', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->alterColumn('driver_config', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('times', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('server_assignments', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('descriptions', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('capabilities', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('server_discounts', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('time_badges', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('dynamic_pricing', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('categories')
        ->addColumn('description', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('card_color', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('card_glow', 'boolean', [
            'nullable' => false,
            'defaultValue' => '0',
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('card_glow_color', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('card_image_mode', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
        $this->table('rule_categories')
        ->addColumn('description', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('icon', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
        $this->table('role_sync_rules')
        ->addForeignKey(['server_id'], 'servers', ['id'], [
            'name' => 'flute_role_sync_rules_foreign_server_id_697f9074550df',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->addIndex(['server_id'], ['name' => 'flute_role_sync_rules_index_server_id_697f9074550d9', 'unique' => false])
        ->addIndex(['driver'], ['name' => 'flute_role_sync_rules_index_driver_697f907456e97', 'unique' => false])
        ->addColumn('driver', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('params', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('action', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('remove_on_fail', 'boolean', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('server_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('review_replies')
        ->addColumn('user_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('reviews')
        ->addColumn('dislikes', 'integer', [
            'nullable' => false,
            'defaultValue' => '0',
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('anonymous', 'boolean', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('news_articles')
        ->alterColumn('tags', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('server_statuses')
        ->alterColumn('players_data', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('additional', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('inventory_items')
        ->alterColumn('item_data', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('gift_code_rewards')
        ->alterColumn('driver_data', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('gift_code_activations')
        ->alterColumn('rewards_given', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('gift_codes')
        ->alterColumn('allowed_server_ids', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('demo_rounds')
        ->alterColumn('players_json', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('events_json', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('chat_json', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('demos')
        ->alterColumn('summary', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('parser_summary', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('parser_rounds', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('parser_timeline_index', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('parser_voice_index', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('clan_rewards')
        ->addForeignKey(['server_id'], 'servers', ['id'], [
            'name' => 'flute_clan_rewards_foreign_server_id_69b5089684b3b',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->addIndex(['server_id'], ['name' => 'flute_clan_rewards_index_server_id_69b5089684b36', 'unique' => false])
        ->addColumn('server_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('chat_filter_rules')
        ->addForeignKey(['created_by_id'], 'users', ['id'], [
            'name' => 'flute_chat_filter_rules_foreign_created_by_id_6967c52fd5ad4',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->addIndex(['created_by_id'], ['name' => 'flute_chat_filter_rules_index_created_by_id_6967c52fd5ac3', 'unique' => false])
        ->addColumn('created_by_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('application_type_actions')
        ->alterColumn('config', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('application_fields')
        ->alterColumn('options', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('validation', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('application_types')
        ->alterColumn('allowed_roles', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('moderator_roles', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('analytics_events')
        ->alterColumn('metadata', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('user_social_networks')
        ->alterColumn('additional', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('user_action_logs')
        ->addColumn('details', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('url', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('action_date', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('data', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('servers')
        ->alterColumn('panel_identifier', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->update();
        $this->table('promo_code_roles')
        ->alterIndex(['promoCode_id', 'role_id'], [
            'name' => 'flute_promo_code_roles_index_promocode_id_role_id_68548f5d1b041',
            'unique' => true,
        ])
        ->update();
        $this->table('player_identities')
        ->dropForeignKey(['player_id'])
        ->alterColumn('meta', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('payment_invoices')
        ->alterColumn('additional', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('promo_codes')
        ->addColumn('allowed_roles', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('panel_connections')
        ->alterColumn('type', 'string', ['nullable' => false, 'defaultValue' => 'pterodactyl', 'size' => 32, 'comment' => ''])
        ->alterColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('page_blocks')
        ->alterColumn('gridstack', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('settings', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('conditions', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('pages')
        ->addColumn('gap', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('visibleOnlyForGuests', 'boolean', [
            'nullable' => false,
            'defaultValue' => '0',
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('visibleOnlyForLoggedIn', 'boolean', [
            'nullable' => false,
            'defaultValue' => '0',
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->dropColumn('visible_only_for_guests')
        ->dropColumn('visible_only_for_logged_in')
        ->update();
        $this->table('global_page_block_permissions')
        ->alterIndex(['globalPageBlock_id', 'permission_id'], ['name' => 'd57cb0ef16f41cbd43bbb8cd94c0f41f', 'unique' => true])
        ->update();
        $this->table('global_page_blocks')
        ->alterColumn('gridstack', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('settings', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('excluded_paths', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('conditions', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('dead_letter_jobs')
        ->alterColumn('id', 'bigPrimary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 20,
            'autoIncrement' => true,
            'unsigned' => true,
            'zerofill' => false,
            'comment' => '',
        ])
        ->alterColumn('payload', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->alterColumn('attempts', 'tinyInteger', [
            'nullable' => false,
            'defaultValue' => '0',
            'size' => 3,
            'autoIncrement' => false,
            'unsigned' => true,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('currency_payment_gateways')
        ->alterIndex(['currency_id', 'paymentGateway_id'], ['name' => '760319621f86717dfa7a7c8e96687e49', 'unique' => true])
        ->update();
        $this->table('crash_occurrences')
        ->alterColumn('payload', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('builder_template_parts')
        ->alterColumn('area', 'enum', [
            'nullable' => false,
            'defaultValue' => null,
            'values' => [
                'head_end',
                'body_start',
                'header',
                'after_header',
                'sidebar',
                'main',
                'before_footer',
                'footer',
                'body_end',
            ],
            'comment' => 'R-5 seam allowlist — sourced from BuilderArea::values().',
        ])
        ->alterColumn('scope', 'enum', [
            'nullable' => false,
            'defaultValue' => 'global',
            'values' => ['global', 'page'],
            'comment' => 'Sharing scope — global (shared) | page (page-bound override).',
        ])
        ->update();
        $this->table('builder_symbols')
        ->dropColumn('params')
        ->dropColumn('description')
        ->update();
        $this->table('builder_scheduled_publish')
        ->alterColumn('subject_type', 'string', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 32,
            'comment' => 'Builder subject kind — page today; layout/symbol reserved.',
        ])
        ->alterColumn('status', 'enum', [
            'nullable' => false,
            'defaultValue' => 'pending',
            'values' => ['pending', 'fired', 'cancelled', 'failed'],
            'comment' => 'Closed status set — see BuilderScheduledPublish::STATUSES.',
        ])
        ->alterColumn('op_id', 'string', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 64,
            'comment' => 'Client-supplied idempotency token — replays return the existing row.',
        ])
        ->update();
        $this->table('builder_patterns')
        ->alterColumn('key', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 190, 'comment' => ''])
        ->alterColumn('category', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->alterColumn('scope', 'string', ['nullable' => false, 'defaultValue' => 'global', 'size' => 16, 'comment' => ''])
        ->alterColumn('origin_module', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 128, 'comment' => ''])
        ->update();
        $this->table('builder_page_revisions')
        ->addColumn('op_log_summary', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
        $this->table('builder_pages')
        ->alterColumn('kind', 'string', ['nullable' => false, 'defaultValue' => 'PUBLIC', 'size' => 16, 'comment' => ''])
        ->update();
        $this->table('builder_op_logs')
        ->alterColumn('op_id', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->alterColumn('position_str', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->update();
        $this->table('builder_form_submissions')
        ->alterColumn('payload', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('builder_form_definitions')
        ->alterColumn('form_key', 'string', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 190,
            'comment' => 'Stable identifier grouping submissions + the typed field schema.',
        ])
        ->alterColumn('fields', 'text', [
            'nullable' => true,
            'defaultValue' => null,
            'comment' => 'Typed field schema JSON: [{fieldId,name,label,type,required,options?,...}].',
        ])
        ->update();
        $this->table('builder_empty_state_dismissals')
        ->alterColumn('subject_kind', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->update();
        $this->table('builder_classes')
        ->alterColumn('tokens', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('balance_histories')
        ->alterColumn('additional', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('audit_logs')
        ->dropForeignKey(['actor_id'])
        ->dropIndex(['actor_id'])
        ->alterColumn('payload', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('api_key_permissions')
        ->alterIndex(['apiKey_id', 'permission_id'], ['name' => 'a192199379e03449af88d6d8301566cc', 'unique' => true])
        ->update();
        $this->table('api_keys')
        ->alterColumn('scopes', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
    }
}
