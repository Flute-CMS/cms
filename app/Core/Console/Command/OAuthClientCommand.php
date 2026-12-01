<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use DateTimeImmutable;
use Flute\Core\Api\OAuth\OAuthScopes;
use Flute\Core\Database\Entities\OAuthClient;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class OAuthClientCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('oauth:client')
            ->setDescription('Register an OAuth2/OIDC client (Login with your site).')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Human-readable application name')
            ->addOption(
                'redirect',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Allowed redirect URI (repeatable)',
            )
            ->addOption(
                'scope',
                null,
                InputOption::VALUE_REQUIRED,
                'Comma-separated scopes (OIDC and/or api resource scopes)',
                implode(',', OAuthScopes::all()),
            )
            ->addOption(
                'grants',
                null,
                InputOption::VALUE_REQUIRED,
                'Comma-separated grant types',
                'authorization_code,refresh_token',
            )
            ->addOption('public', null, InputOption::VALUE_NONE, 'Public client (no secret, PKCE required)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $name = (string) $input->getOption('name');
        $redirects = array_values(array_filter((array) $input->getOption('redirect')));

        if ($name === '' || $redirects === []) {
            $io->error('Both --name and at least one --redirect are required.');

            return Command::FAILURE;
        }

        $scopes = $this->resolveScopes(array_map('trim', explode(',', (string) $input->getOption('scope'))));
        if ($scopes === []) {
            $io->error('No valid scopes. Use OIDC (openid, profile, email) or api resource scopes (e.g. users:read).');

            return Command::FAILURE;
        }

        $grants = array_values(array_filter(array_map('trim', explode(',', (string) $input->getOption('grants')))));
        if ($grants === []) {
            $grants = ['authorization_code'];
        }

        $public = (bool) $input->getOption('public');
        $clientId = 'client_' . bin2hex(random_bytes(8));
        $secret = $public ? null : 'secret_' . bin2hex(random_bytes(24));

        try {
            $client = new OAuthClient();
            $client->clientId = $clientId;
            $client->secret = $secret !== null ? OAuthClient::hashSecret($secret) : null;
            $client->name = $name;
            $client->redirectUris = $redirects;
            $client->scopes = $scopes;
            $client->grants = $grants;
            $client->confidential = !$public;
            $client->createdAt = new DateTimeImmutable();
            $client->saveOrFail();
        } catch (Throwable $e) {
            $io->error('Failed to create client: ' . $e->getMessage());

            return Command::FAILURE;
        }

        $io->success('OAuth client registered.');
        $io->definitionList(
            ['client_id' => $clientId],
            ['client_secret' => $secret ?? '(public client — PKCE only)'],
            ['name' => $name],
            ['redirect_uris' => implode(', ', $redirects)],
            ['scopes' => implode(' ', $scopes)],
            ['grants' => implode(', ', $grants)],
        );
        $io->warning('Store the client_secret now — it is not recoverable.');

        return Command::SUCCESS;
    }

    /**
     * Keeps OIDC scopes and API resource scopes; a client may mix both.
     *
     * @param list<string> $requested
     * @return list<string>
     */
    private function resolveScopes(array $requested): array
    {
        $scopeRegistry = app(\Flute\Core\Api\Scope\ScopeRegistry::class);

        $valid = [];
        foreach ($requested as $scope) {
            if ($scope === '') {
                continue;
            }

            if (in_array($scope, OAuthScopes::all(), true) || $scopeRegistry->has($scope)) {
                $valid[$scope] = true;
            }
        }

        return array_keys($valid);
    }
}
