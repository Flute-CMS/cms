<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Pages\ServerAddPage;
use Flute\Admin\Packages\Server\Support\ServerAddDraft;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;

final class AddServerAddressAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $wizard = ServerAddDraft::token($ctx);
        $mod = (string) ( ServerAddDraft::get($wizard)['mod'] ?? '' );
        if ($mod === '') {
            return ServerAddPage::expired();
        }

        [$ip, $port] = ServerAddDraft::parseAddress(
            (string) $ctx->input('address', ''),
            ServerAddDraft::defaultPort($mod),
        );

        $errors = [];
        if ($ip === '' || !preg_match(ServerAddDraft::HOST, $ip)) {
            $errors['address'] = __('admin-server.add.address.invalid');
        }

        foreach (['port' => $port, 'settings__query_port' => null, 'settings__rcon_port' => null] as $key => $value) {
            $value ??= trim((string) $ctx->input($key, ''));
            $int = filter_var($value, FILTER_VALIDATE_INT);
            $optional = $key !== 'port' && $value === '';
            if (!$optional && ( $int === false || $int < 1 || $int > 65535 )) {
                $errors[$key === 'port' ? 'address' : $key] = __('admin-server.fields.port.help');
            }
        }

        if ($errors === []) {
            $same = Server::query()
                ->where('ip', $ip)
                ->where('port', (int) $port)
                ->fetchOne();
            if ($same instanceof Server) {
                $errors['address'] = __('admin-server.add.address.taken', ['%name%' => $same->name]);
            }
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $values = [
            'ip' => $ip,
            'port' => $port,
            'name' => trim((string) $ctx->input('name', '')),
            'display_ip' => trim((string) $ctx->input('display_ip', '')),
            'settings__query_port' => trim((string) $ctx->input('settings__query_port', '')),
            'settings__rcon_port' => trim((string) $ctx->input('settings__rcon_port', '')),
        ];

        // An empty password field on a revisit keeps the one already given.
        $rcon = trim((string) $ctx->input('rcon', ''));
        if ($rcon !== '') {
            $values['rcon'] = $rcon;
        }
        $token = trim((string) $ctx->input('settings__query_token', ''));
        if ($token !== '') {
            $values['settings__query_token'] = $token;
        }

        ServerAddDraft::merge($wizard, $values);
        ServerAddDraft::putStatus($wizard, []); // a new address invalidates the last check

        if ($ctx->input('skip_check') !== null) {
            return ( new AddServerCreateAction() )($ctx);
        }

        return ActionResult::make()->location(ServerAddPage::url('check', $wizard));
    }
}
