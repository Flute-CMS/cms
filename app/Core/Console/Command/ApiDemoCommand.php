<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Cycle\ActiveRecord\ActiveRecord;
use DateTimeImmutable;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\Auth\SocialLoginBridge;
use Flute\Core\Api\Auth\TokenAbilities;
use Flute\Core\Api\Auth\UserProfilePresenter;
use Flute\Core\Api\Http\Controllers\WebhookApiController;
use Flute\Core\Api\OAuth\OAuthScopes;
use Flute\Core\Api\OAuth\OAuthServer;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Database\Entities\OAuthAuthCode;
use Flute\Core\Database\Entities\OAuthClient;
use Flute\Core\Database\Entities\OAuthRefreshToken;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Queue\DatabaseQueue;
use Flute\Core\Queue\Jobs\WebhookDeliveryJob;
use Flute\Core\Queue\QueueService;
use Flute\Core\Webhooks\WebhookService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Runs every API feature end-to-end against the live database and writes an HTML report of the real requests and responses.
 * Demo artifacts are cleaned up afterwards; the report keeps the captured values.
 */
class ApiDemoCommand extends Command
{
    /** @var list<array{title: string, note: string, data: mixed, ok: bool}> */
    private array $steps = [];

    /** @var list<int> */
    private array $queuedJobs = [];

    protected function configure(): void
    {
        $this
            ->setName('api:demo')
            ->setDescription('Run every API feature end-to-end and write an HTML report.')
            ->addOption('html', null, InputOption::VALUE_REQUIRED, 'Output HTML path', 'storage/app/api-demo.html');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!is_development()) {
            $io->error('api:demo creates real OAuth clients, tokens and webhooks — development mode only.');

            return Command::FAILURE;
        }

        $cleanup = [];

        $user = User::query()->load(['roles', 'roles.permissions'])->limit(1)->fetchOne();
        if (!$user instanceof User) {
            $io->error('No user in the database to run the demo against.');

            return Command::FAILURE;
        }

        $io->title('Flute API — live demo');
        $io->text('Acting as user #' . $user->id . ' (' . $user->name . ')');

        try {
            $this->demoPersonalToken($user);
            $this->demoOAuth($user, $cleanup);
            $this->demoClientCredentials($cleanup);
            $this->demoWebhooks($user, $cleanup);
            $this->demoSocialBridge($user);
        } catch (Throwable $e) {
            $this->step('Fatal', 'The demo hit an error', $e->getMessage(), false);
            $io->error($e->getMessage());
        } finally {
            foreach ($cleanup as $entity) {
                try {
                    $entity->delete();
                } catch (Throwable $e) {
                    logs()->warning($e);
                }
            }
            foreach ($this->queuedJobs as $jobId) {
                try {
                    app(DatabaseQueue::class)->delete($jobId);
                } catch (Throwable $e) {
                    logs()->warning($e);
                }
            }
        }

        $path = (string) $input->getOption('html');
        $absolute = str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)
            ? $path
            : rtrim(defined('BASE_PATH') ? BASE_PATH : getcwd() . DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . $path;

        file_put_contents($absolute, $this->renderHtml($user));

        foreach ($this->steps as $s) {
            $io->writeln(( $s['ok'] ? '<info>✓</info> ' : '<error>✗</error> ' ) . $s['title'] . ' — ' . $s['note']);
        }

        $io->success('Report written: ' . $absolute);
        $io->text('Open it in a browser to see every request/response.');

        return Command::SUCCESS;
    }

    private function demoPersonalToken(User $user): void
    {
        $pats = app(PersonalAccessTokenService::class);
        $new = $pats->issue($user, 'Demo device', [TokenAbilities::PROFILE_READ, TokenAbilities::BALANCE_READ]);

        $resolved = $pats->resolve($new->plainTextToken);

        $this->step(
            'Personal access token',
            'Login-style token + /auth/me profile',
            [
                'issued' => $new->toArray(),
                'resolves_to_user' => $resolved?->user->id,
                'me' => $resolved === null
                    ? null
                    : UserProfilePresenter::present($resolved->user, includeBalance: true, includeEmail: true),
            ],
            $resolved !== null,
        );

        $pats->revoke($user, $new->token->id);
    }

    /** @param list<ActiveRecord> $cleanup */
    private function demoOAuth(User $user, array &$cleanup): void
    {
        $server = app(OAuthServer::class);
        $pats = app(PersonalAccessTokenService::class);

        $secret = 'secret_' . bin2hex(random_bytes(12));
        $client = new OAuthClient();
        $client->clientId = 'demo_' . bin2hex(random_bytes(5));
        $client->secret = OAuthClient::hashSecret($secret);
        $client->name = 'Demo App';
        $client->redirectUris = ['https://demo.app/callback'];
        $client->scopes = ['openid', 'profile', 'email'];
        $client->grants = ['authorization_code', 'refresh_token'];
        $client->confidential = true;
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();
        $cleanup[] = $client;

        // PKCE (as a public/native client would)
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $req = $server->validateAuthorize([
            'client_id' => $client->clientId,
            'redirect_uri' => 'https://demo.app/callback',
            'response_type' => 'code',
            'scope' => 'openid profile email',
            'state' => 'demo-state',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);

        $code = $server->issueCode(
            $req['client'],
            $user,
            'https://demo.app/callback',
            $req['scopes'],
            $challenge,
            'S256',
        );

        $tok = $server->exchangeAuthorizationCode([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $client->clientId,
            'client_secret' => $secret,
            'redirect_uri' => 'https://demo.app/callback',
            'code_verifier' => $verifier,
        ]);

        $accessPat = $pats->resolve($tok['access_token']);
        $claims = OAuthScopes::claims($accessPat->user, $accessPat->abilityList());

        $this->step(
            'OAuth2 / OIDC — authorization code + PKCE',
            'Login-with-your-site → token + userinfo',
            [
                'authorize_url' =>
                    '/oauth/authorize?client_id='
                        . $client->clientId
                        . '&redirect_uri=https://demo.app/callback&response_type=code&scope=openid+profile+email&code_challenge='
                        . $challenge
                        . '&code_challenge_method=S256&state=demo-state',
                'token_response' => $this->maskTokens($tok),
                'userinfo' => $claims,
            ],
            isset($tok['access_token']),
        );

        $tok2 = $server->refreshAccessToken([
            'grant_type' => 'refresh_token',
            'refresh_token' => $tok['refresh_token'],
            'client_id' => $client->clientId,
            'client_secret' => $secret,
        ]);

        $this->step(
            'OAuth2 — refresh token rotation',
            'Old access token revoked, new pair issued',
            [
                'old_access_still_valid' => $pats->resolve($tok['access_token']) !== null,
                'new_token_response' => $this->maskTokens($tok2),
            ],
            $pats->resolve($tok['access_token']) === null,
        );

        foreach (PersonalAccessToken::query()->where('client_id', $client->clientId)->fetchAll() as $t) {
            $cleanup[] = $t;
        }
        foreach (OAuthRefreshToken::findAll(['client_id' => $client->clientId]) as $t) {
            $cleanup[] = $t;
        }
        foreach (OAuthAuthCode::findAll(['client_id' => $client->clientId]) as $t) {
            $cleanup[] = $t;
        }
    }

    /** @param list<ActiveRecord> $cleanup */
    private function demoClientCredentials(array &$cleanup): void
    {
        $server = app(OAuthServer::class);
        $scopes = app(ScopeRegistry::class);
        $apiScope = $scopes->has('users:read') ? 'users:read' : $scopes->all()[0]['scope'] ?? 'users:read';

        $secret = 'secret_' . bin2hex(random_bytes(12));
        $client = new OAuthClient();
        $client->clientId = 'demo_m2m_' . bin2hex(random_bytes(4));
        $client->secret = OAuthClient::hashSecret($secret);
        $client->name = 'Demo Backend';
        $client->redirectUris = [];
        $client->scopes = [$apiScope];
        $client->grants = ['client_credentials'];
        $client->confidential = true;
        $client->createdAt = new DateTimeImmutable();
        $client->saveOrFail();
        $cleanup[] = $client;

        $tok = $server->issueClientCredentials([
            'grant_type' => 'client_credentials',
            'client_id' => $client->clientId,
            'client_secret' => $secret,
            'scope' => $apiScope,
        ]);

        $key = ApiKey::findByPlainKey($tok['access_token']);
        [$resource, $access] = array_pad(explode(':', $apiScope), 2, 'read');

        $this->step(
            'OAuth2 — client_credentials (machine-to-machine)',
            'Server token = ApiKey + scopes',
            [
                'token_response' => $this->maskTokens($tok),
                'resolves_to_api_key' => $key?->id,
                'scope_satisfies_' . $apiScope => $key
                    ? $scopes->satisfies($key->scopeList(), $resource, $access)
                    : false,
            ],
            $key instanceof ApiKey,
        );

        foreach (ApiKey::findAll(['client_id' => $client->clientId]) as $k) {
            $cleanup[] = $k;
        }
    }

    /**
     * Degrades to a labelled skip when the owner or URL is not eligible, instead of aborting the command.
     * @param list<ActiveRecord> $cleanup
     */
    private function demoWebhooks(User $user, array &$cleanup): void
    {
        $owner = $user->hasPermission(WebhookApiController::PERMISSION) ? $user : $this->findBossUser();

        if ($owner === null) {
            $this->step(
                'Webhooks',
                'Skipped — no admin.boss user in the database to own the demo subscription',
                [],
                true,
            );

            return;
        }

        try {
            $svc = app(WebhookService::class);
            $res = $svc->register($owner, 'https://httpbin.org/anything', ['user.registered', 'payment.completed']);
        } catch (Throwable $e) {
            $this->step('Webhooks', 'Skipped — ' . $e->getMessage(), [], true);

            return;
        }

        $sub = $res['subscription'];
        $cleanup[] = $sub;

        $body = json_encode(['id' => 'demo', 'event' => 'user.registered', 'data' => ['user' => ['id' => $owner->id]]]);
        $signature = hash_hmac('sha256', (string) $body, $res['secret']);

        // Straight to the demo subscription: dispatch() would hand the made-up event to every real subscriber.
        $jobId = app(QueueService::class)->push(WebhookDeliveryJob::class, [
            'subscription_id' => $sub->id,
            'event' => 'user.registered',
            'data' => ['user' => ['id' => $owner->id, 'name' => $owner->name]],
            'delivery_id' => bin2hex(random_bytes(16)),
        ]);
        if ($jobId > 0) {
            $this->queuedJobs[] = $jobId;
        }

        $this->step(
            'Webhooks',
            'Register + HMAC-signed delivery via queue (owner #' . $owner->id . ')',
            [
                'subscription' => ['id' => $sub->id, 'url' => $sub->url, 'events' => $sub->events],
                'secret_shown_once' => substr($res['secret'], 0, 12) . '…',
                'sample_signature_header' => 'X-Flute-Signature: sha256=' . $signature,
                'deliveries_enqueued' => 1,
            ],
            $sub->id > 0,
        );
    }

    private function findBossUser(): ?User
    {
        foreach (User::query()->load(['roles', 'roles.permissions'])->fetchAll() as $candidate) {
            if ($candidate->hasPermission(WebhookApiController::PERMISSION)) {
                return $candidate;
            }
        }

        return null;
    }

    private function demoSocialBridge(User $user): void
    {
        // Temporarily allow a demo deep-link so the code round-trip works.
        $original = config('api.auth.social_return_allowlist', []);
        config()->set('api.auth.social_return_allowlist', ['fluteapp://']);

        $bridge = app(SocialLoginBridge::class);
        $code = $bridge->issueCode($user);
        $exchanged = $bridge->exchangeCode($code);
        $reused = $bridge->exchangeCode($code);

        $this->step(
            'Native social deep-link',
            'One-time code → token (single-use)',
            [
                'start_url' => '/api/v1/auth/social/Steam/start?redirect=fluteapp://auth',
                'callback_deep_link' => 'fluteapp://auth?code=' . substr($code, 0, 12) . '…',
                'exchange_returns_user' => $exchanged?->id,
                'code_reuse_blocked' => $reused === null,
            ],
            $exchanged instanceof User && $reused === null,
        );

        config()->set('api.auth.social_return_allowlist', $original);
    }

    /**
     * @param array<string, mixed> $tok
     * @return array<string, mixed>
     */
    private function maskTokens(array $tok): array
    {
        foreach (['access_token', 'refresh_token'] as $key) {
            if (isset($tok[$key]) && is_string($tok[$key])) {
                $tok[$key] = substr($tok[$key], 0, 16) . '…' . substr($tok[$key], -4);
            }
        }

        return $tok;
    }

    private function step(string $title, string $note, mixed $data, bool $ok): void
    {
        $this->steps[] = ['title' => $title, 'note' => $note, 'data' => $data, 'ok' => $ok];
    }

    private function renderHtml(User $user): string
    {
        $steps = [];
        foreach ($this->steps as $i => $s) {
            $steps[] = [
                'n' => $i + 1,
                'title' => $s['title'],
                'note' => $s['note'],
                'ok' => $s['ok'],
                'json' => json_encode($s['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ];
        }

        return (string) view('flute::pages.api-demo-report', [
            'app' => (string) config('app.name', 'Flute'),
            'who' => '#' . $user->id . ' ' . $user->name,
            'total' => count($this->steps),
            'passed' => count(array_filter($this->steps, static fn($s) => $s['ok'])),
            'steps' => $steps,
        ]);
    }
}
