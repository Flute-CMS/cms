<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Integrations\IntegrationCatalog;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Fields\CheckBox;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Services\DatabaseService;
use Throwable;

/**
 * Shared by the add-server wizard and the server page. Only a database that answers live is saved.
 */
final class PluginConnect
{
    public const OTHER = '__other';

    /**
     * Picker tiles: GameLink, then plugins registered for this game, then Another plugin.
     *
     * @param callable(string): string $connectUrl
     */
    public static function picker(Server $server, callable $connectUrl, ?string $linkUrl): Component
    {
        $mod = (string) $server->mod;
        $mine = IntegrationCatalog::pluginsFor($mod);
        $connected = [];
        foreach (self::connections($server) as $conn) {
            $connected[$conn->integration] = true;
        }

        return self::raw('server-plugin-picker', 'admin-server::plugins.picker', [
            'game' => ServerGames::name($mod),
            'plugins' => $mine,
            'connected' => $connected,
            'connectUrl' => $connectUrl,
            'otherUrl' => IntegrationCatalog::names() !== [] ? $connectUrl(self::OTHER) : null,
            'linkUrl' => $linkUrl,
            'hasLink' => (string) ( $server->connect_token_prefix ?? '' ) !== '',
            'linkLive' => LinkLiveState::get($server->id) !== null,
        ]);
    }

    /**
     * No database involved.
     *
     * @return list<Component>
     */
    public static function linkSetup(Server $server, string $back, string $done): array
    {
        return [
            Component::make('wizard-heading')->props([
                'title' => 'admin-server.plugins.link.title',
                'lead' => 'admin-server.plugins.link.lead',
            ]),
            self::raw('server-plugin-link', 'admin-server::server-view.connect', [
                'server' => $server,
                'hasToken' => (string) ( $server->connect_token_prefix ?? '' ) !== '',
                'siteUrl' => rtrim((string) url('/'), '/'),
                'fragment' => 'server-plugin-link',
            ]),
            Component::make('wizard-footer')->props([
                'back' => $back,
                'href' => $done,
                'label' => 'admin-server.plugins.link.done',
            ]),
        ];
    }

    /**
     * Database step: the heading names the plugin in its lead, never in the question.
     * @return list<Component|Form>
     */
    public static function step(
        Server $server,
        string $key,
        ?DatabaseConnection $connection,
        string $action,
        string $back,
    ): array {
        $lead = $key === self::OTHER
            ? __('admin-server.plugins.connect.lead_other')
            : __('admin-server.plugins.connect.lead', ['%name%' => IntegrationCatalog::plugin($key)['label']]);

        return [
            Component::make('wizard-heading')->props([
                'title' => 'admin-server.plugins.connect.title',
                'lead' => $lead,
                'docs' => 'servers/plugins',
            ]),
            self::form($server, $key, $connection, $action, $back),
        ];
    }

    /**
     * Where the plugin's database is; with another connection on record, reuse it first (no credentials to retype).
     */
    public static function form(
        Server $server,
        string $key,
        ?DatabaseConnection $connection,
        string $action,
        string $back,
    ): Form {
        $plugin = IntegrationCatalog::plugin($key);
        $stored = $connection?->getAdditional() ?? [];
        $sources = PluginSources::labels($server, $connection, $key);

        $input = static fn(string $name, string $value, string $type = 'text'): Input => Input::make(
            $name,
            __('admin-server.db.fields.' . $name . '.label'),
        )
            ->type($type)
            ->placeholder(__('admin-server.db.fields.' . $name . '.placeholder'))
            ->value($value)
            ->required();

        $own = PluginOwnFields::fields($plugin, $stored);

        $fields = [
            Component::make('grid', 'server-plugin-where')
                ->props(['columns' => 2])
                ->children([
                    $input('host', (string) ( $stored['host'] ?? '' )),
                    $input('port', (string) ( $stored['port'] ?? '3306' ), 'number'),
                ]),
            Component::make('grid', 'server-plugin-who')
                ->props(['columns' => 2])
                ->children([
                    $input('database', (string) ( $connection->dbname ?? '' )),
                    $input('user', (string) ( $stored['user'] ?? '' )),
                ]),
            Input::make('password', __('admin-server.db.fields.password.label'))
                ->type('password')
                ->placeholder(( $stored['password'] ?? '' ) !== '' ? __('admin-server.add.rcon_keep') : ''),
            ...(
                ( $stored['password'] ?? '' ) !== ''
                    ? [CheckBox::make('password' . SettingsPersister::CLEAR_SUFFIX, __('def.clear_stored_secret'))]
                    : []
            ),
            Component::make('disclosure', 'server-plugin-more')
                ->props(['label' => 'def.more_options'])
                ->children([
                    Select::make('driver', __('admin-server.db.fields.driver.label'))
                        ->options(['mysql' => 'MySQL / MariaDB', 'pgsql' => 'PostgreSQL'])
                        ->value((string) ( $stored['driver'] ?? 'mysql' )),
                    ...( $sources === [] ? $own : [] ),
                ]),
        ];

        $head = [];
        if ($key === self::OTHER) {
            // A plugin nobody registered for this game: picked among what installed modules read, or typed in.
            $head[] = Picker::make('plugin', __('admin-server.plugins.connect.key.label'))
                ->options(IntegrationCatalog::names())
                ->single()
                ->allowCustom()
                ->help(__('admin-server.plugins.connect.key.help'))
                ->required();
        } else {
            $head[] = Hidden::make('plugin')->value($key);
        }

        if ($sources !== []) {
            $head[] = Select::make('source', __('admin-server.plugins.connect.where'))
                ->options($sources + ['new' => __('admin-server.plugins.connect.other_db')])
                ->allowEmpty(false)
                // Another plugin's database is offered first only when it holds this plugin's tables.
                ->value(
                    $connection === null && PluginSources::verifies($key) ? (string) array_key_first($sources) : 'new',
                );
            $fields = [
                Component::make('when', 'server-plugin-new-db')
                    ->props(['field' => 'source', 'value' => 'new'])
                    ->children($fields),
                // The plugin's own fields apply whichever database is picked.
                ...$own,
            ];
        }

        return Form::make('server-plugin-connect')
            ->action($action)
            ->method('post')
            ->dirtyGuard(false)
            ->fields([
                ...$head,
                ...$fields,
                Component::make('wizard-footer')->props([
                    'back' => $back,
                    'label' => 'admin-server.plugins.connect.submit',
                ]),
            ]);
    }

    /**
     * Returns the saved connection, or the result to send back (validation errors or the database did not answer).
     */
    public static function save(
        PageContext $ctx,
        Server $server,
        ?DatabaseConnection $connection,
    ): ActionResult|DatabaseConnection {
        $key = trim((string) $ctx->input('plugin', ''));
        if ($key === '' || $key === self::OTHER || mb_strlen($key) > 64) {
            return ActionResult::make()->validationErrors(['plugin' => __('admin-server.dbw.integration.required')]);
        }

        // One connection per plugin per server: connecting it again edits it.
        $connection ??= self::connections($server)[$key] ?? null;
        $source = (string) $ctx->input('source', 'new');

        if ($source !== 'new' && $source !== '') {
            $from = PluginSources::all($server, $connection)[(int) $source] ?? null;
            if ($from === null) {
                return ActionResult::make()->validationErrors(['source' => __('admin-server.plugins.connect.gone')]);
            }
            $values = PluginSources::credentials($from);
        } else {
            $values = [
                'driver' => trim((string) $ctx->input('driver', 'mysql')),
                'host' => trim((string) $ctx->input('host', '')),
                'port' => trim((string) $ctx->input('port', '')),
                'database' => trim((string) $ctx->input('database', '')),
                'user' => trim((string) $ctx->input('user', '')),
                'password' => (string) $ctx->input('password', ''),
            ];
            $cleared = filter_var(
                $ctx->input('password' . SettingsPersister::CLEAR_SUFFIX, false),
                FILTER_VALIDATE_BOOLEAN,
            );
            if ($cleared) {
                $values['password' . SettingsPersister::CLEAR_SUFFIX] = '1';
            }
            // The stored secret only follows an unchanged target (no exfiltration).
            if ($values['password'] === '' && $connection !== null && !$cleared) {
                $values['password'] = DbConnectionProbe::reusablePassword($connection, $values);
                $had = (string) ( $connection->getAdditional()['password'] ?? '' ) !== '';
                if ($had && $values['password'] === '') {
                    return ActionResult::make()->validationErrors([
                        'password' => __('admin-server.dbw.database.retype_password'),
                    ]);
                }
            }
        }

        $errors = ( new DbConnectionSaver() )->validate($values + ['name' => $key]);
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $result = ( new DbConnectionProbe() )->probe(
            $values['driver'],
            $values['host'],
            (int) $values['port'],
            $values['database'],
            $values['user'],
            $values['password'],
        );
        if ($result !== true) {
            return ActionResult::make()->validationErrors([
                '_form' => $result,
            ]);
        }
        $missing = PluginSources::missingTable($key, $values);
        if ($missing !== null) {
            return ActionResult::make()->validationErrors(['_form' => __('admin-server.plugins.connect.no_tables', [
                '%name%' => IntegrationCatalog::plugin($key)['label'],
                '%table%' => $missing,
            ])]);
        }

        $isEdit = $connection !== null;
        $target = $connection ?? new DatabaseConnection();
        $own = PluginOwnFields::values($ctx, IntegrationCatalog::plugin($key), $target->getAdditional());
        ( new DbConnectionSaver() )->save($target, $server, $values + ['name' => $key]);
        // The saver writes the connection anew: what the plugin's own fields hold is put back from the form.
        if ($own !== []) {
            $target->additional = $own + $target->getAdditional();
        }
        $target->recordCheck(true);
        cache()->delete(self::countKey($target));

        ( new ServerAuditor() )->dbConnection(
            $isEdit ? 'admin.server.db_connection_updated' : 'admin.server.db_connection_created',
            $target,
            $server,
        );

        return $target;
    }

    /**
     * @return list<array{id: int, plugin: array<string, mixed>, tone: string, text: string, detail: ?string}>
     */
    public static function rows(Server $server): array
    {
        $rows = [];
        foreach (self::connections($server) as $conn) {
            $plugin = IntegrationCatalog::plugin($conn->integration);
            $status = $conn->lastStatus();
            $count = $status === 'ok' ? self::count($conn, $plugin, $server) : null;
            $rows[] = [
                'id' => (int) $conn->id,
                'plugin' => $plugin,
                'tone' => match ($status) {
                    'ok' => 'success',
                    'error' => 'danger',
                    default => 'muted',
                },
                'text' => match (true) {
                    $status === 'error' => __('admin-server.plugins.status.broken'),
                    $status === null => __('admin-server.plugins.status.unchecked'),
                    $count !== null => __('admin-server.plugins.status.ok')
                        . ' · '
                        . __($plugin['count']['label'], [
                            '%count%' => number_format($count, 0, ',', ' '),
                        ]),
                    default => __('admin-server.plugins.status.ok'),
                },
                'detail' => $status === 'error'
                    ? $conn->lastError()
                    : $conn->dbname . ' · ' . ( $conn->getAdditional()['host'] ?? '' ),
            ];
        }

        return $rows;
    }

    /** @return array<string, DatabaseConnection> integration key => connection */
    public static function connections(Server $server): array
    {
        $out = [];
        foreach ($server->dbconnections as $conn) {
            $out[$conn->integration] ??= $conn;
        }

        return $out;
    }

    /**
     * Rows in the plugin's main table (players in stats, bans…), cached for ten
     * minutes; null when unknown or the query fails.
     *
     * @param array<string, mixed> $plugin
     */
    private static function count(DatabaseConnection $conn, array $plugin, Server $server): ?int
    {
        if ($plugin['count'] === null) {
            return null;
        }

        $cached = cache()->get(self::countKey($conn));
        if (is_int($cached)) {
            return $cached >= 0 ? $cached : null;
        }

        $table = (string) ( $conn->getAdditional()['table_name'] ?? $plugin['count']['table'] );
        if ($table === '') {
            return null;
        }
        try {
            $count = app(DatabaseService::class)->open($conn->integration, $server)->select()->from($table)->count();
        } catch (Throwable) {
            $count = -1; // remember the miss too: no retry storm on every page view
        }
        cache()->set(self::countKey($conn), $count, 600);

        return $count >= 0 ? $count : null;
    }

    public static function countKey(DatabaseConnection $conn): string
    {
        return 'admin.server.plugin_count.' . (int) ( $conn->id ?? 0 );
    }

    /** @param array<string, mixed> $data */
    private static function raw(string $id, string $view, array $data): Component
    {
        return Component::make('raw', $id)->props(['html' => (string) view($view, $data)->toHtml()]);
    }
}
