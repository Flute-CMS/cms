<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Support;

use Flute\Admin\Packages\Players\Tables\PlayerCardTables;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Players\PlayerCard;
use Flute\Core\Players\PlayerPresence;
use Flute\Core\Players\Surfaces\PlaytimeCardLine;

/** What the player card says about the player beside the history: the summary, the account facts, the identities. */
final class PlayerSummary
{
    /**
     * The identity an operator copies first: Steam / game id, else the email.
     *
     * @return array{icon: string, label: string, ref: string}|null
     */
    public static function primaryIdentity(Player $player, ?User $user): ?array
    {
        foreach ($player->identities as $identity) {
            if ($identity->type !== PlayerIdentity::TYPE_USER) {
                return [
                    'icon' => PlayerIdentityLabels::icon($identity->type),
                    'label' => PlayerIdentityLabels::label($identity->type),
                    'ref' => (string) $identity->externalRef,
                ];
            }
        }

        return (
            $user?->email
                ? ['icon' => 'sl.linear.letter', 'label' => __('admin-players.email'), 'ref' => $user->email]
                : null
        );
    }

    /**
     * The numbers an operator checks before acting, then what the modules say about the player in one line each.
     *
     * @param callable(string): bool $can
     * @return list<array{label: string, value: string, dot?: ?string, copy?: bool}>
     */
    public static function facts(Player $player, ?User $user, callable $can): array
    {
        $currency = (string) config('lk.currency_view', '');
        $facts = [];

        if ($user instanceof User) {
            $spent = (float) db()
                ->table('payment_invoices')
                ->select()
                ->where('user_id', $user->id)
                ->where('is_paid', true)
                ->sum('amount');

            $facts[] = [
                'label' => 'admin-players.balance',
                'value' => number_format($user->balance, 2, '.', ' ') . ' ' . $currency,
            ];
            $facts[] = [
                'label' => 'admin-players.spent',
                'value' => number_format($spent, 2, '.', ' ') . ' ' . $currency,
            ];
        }

        $facts[] = [
            'label' => 'admin-players.last_seen',
            'value' => PlayerCardTables::moment($player->lastSeenAt ?? null),
        ];
        $played = isset($player->id) ? app(PlayerPresence::class)->timeOn($player) : 0;
        if ($played > 0) {
            $facts[] = ['label' => 'admin-players.playtime', 'value' => PlaytimeCardLine::duration($played)];
        }
        $facts[] = [
            'label' => 'admin-players.registered',
            'value' => PlayerCardTables::moment($user->createdAt ?? $player->createdAt ?? null, 'd.m.Y'),
        ];

        $viewer = user()->getCurrentUser();
        foreach (isset($player->id)
            ? app(PlayerCard::class)->lines($player, $viewer, $can, [PlaytimeCardLine::class])
            : [] as $line) {
            $facts[] = ['label' => $line->label, 'value' => trim(strip_tags($line->value))];
        }

        return $facts;
    }

    /**
     * How the account signs in and is reached, and the ids support asks for.
     *
     * @return list<array{label: string, value: string, dot?: ?string, copy?: bool}>
     */
    public static function account(Player $player, ?User $user): array
    {
        $facts = [];

        if ($user instanceof User) {
            $facts[] = [
                'label' => 'admin-players.email',
                'value' => $user->email ?: '—',
                'dot' => $user->email ? ( $user->verified ? 'success' : 'warning' ) : null,
                'copy' => (bool) $user->email,
                'stack' => (bool) $user->email,
            ];
            if (LocaleText::isMultilingual()) {
                $facts[] = [
                    'label' => 'admin-users.fields.locale.short',
                    'value' => $user->locale ? __('langs.' . $user->locale) : __('admin-users.fields.locale.site'),
                ];
            }
            $facts[] = [
                'label' => 'admin-players.two_factor',
                'value' => $user->hasTwoFactorEnabled() ? __('admin-players.enabled') : __('admin-players.disabled'),
                'dot' => $user->hasTwoFactorEnabled() ? 'success' : 'muted',
            ];
            $facts[] = [
                'label' => 'admin-players.last_login',
                'value' => PlayerCardTables::moment($user->last_logged),
            ];
        }
        if (isset($player->id)) {
            $facts[] = ['label' => 'admin-players.player_id', 'value' => '#' . $player->id, 'copy' => true];
        }
        if ($user instanceof User) {
            $facts[] = ['label' => 'admin-players.account_id', 'value' => '#' . $user->id, 'copy' => true];
        }

        return $facts;
    }

    /**
     * @return list<array{id: int, type: string, icon: string, ref: string, label: string}>
     */
    public static function identities(Player $player): array
    {
        $out = [];
        foreach ($player->identities as $identity) {
            $out[] = [
                // An account that has played nowhere shows identities that are not stored yet.
                'id' => $identity->id ?? 0,
                'type' => $identity->type,
                'icon' => PlayerIdentityLabels::icon($identity->type),
                'ref' => (string) $identity->externalRef,
                'label' => PlayerIdentityLabels::label($identity->type),
            ];
        }

        return $out;
    }
}
