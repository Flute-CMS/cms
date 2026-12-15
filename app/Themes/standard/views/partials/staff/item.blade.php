@php
    // $origin = the queue or list the record acts through; $queue = the queue it can be taken in.
    // A record of a journal runs nothing: only its links are offered, and none of them leads.
    $own = ['source' => $origin?->key(), 'item' => $item->id];
    $params = $own + ($queue !== null ? ['next' => \Illuminate\Support\Str::after($to(['item' => $after, 'player' => null]), '?')] : []);
    $actions = array_values(array_filter($item->actions, static fn ($action) => $action instanceof \Flute\Core\Players\Values\QuickAction && ($origin !== null || !$action->runs())));
    $surface = \Flute\Core\Moderation\Inbox::ACTIONS_SURFACE;
    $link = $origin !== null
        ? url('staff') . '?' . http_build_query(['view' => $queue !== null ? 'queue' : $view, 'source' => $origin->key(), 'item' => $item->id])
        : $to(['item' => $item->id, 'player' => null]);
    $facts = array_values(array_filter($item->facts, static fn ($fact) => is_array($fact) && ($fact['value'] ?? '') !== ''));
    $evidence = array_values(array_filter($item->evidence, static fn ($one) => $one instanceof \Flute\Core\Moderation\Values\Evidence && $one->usable()));
    $hasRecord = $facts !== [] || $item->url || $evidence !== [] || ($item->body ?? '') !== '';
    $untitled = in_array(trim($item->title), ['', '—', '-'], true);
    $loud = $item->state && $item->tone !== 'neutral';
    $deadline = $item->dueAt === null ? null : __($item->overdue() ? 'staff.due.late' : 'staff.due.left', [
        'time' => \Flute\Core\Moderation\PlayerPanel::age(abs($item->dueAt->getTimestamp() - time())),
    ]);
@endphp
<article class="staff__panel-body staff-item">
    <header class="staff-item__head">
        <div class="staff-item__title-row">
            <h2 @class(['staff-item__title', 'staff-item__title--none' => $untitled])>{{ $untitled ? __('staff.item.untitled') : $item->title }}</h2>
            @if ($item->urgent)
                <x-chip type="danger" variant="soft" size="sm">@t('staff.urgent')</x-chip>
            @endif
            @if ($loud)
                <x-chip :type="$item->tone === 'warning' ? 'default' : $item->tone" :variant="$item->tone === 'warning' ? 'secondary' : 'soft'" size="sm">{{ __($item->state) }}</x-chip>
            @endif
            @if ($deadline !== null && $item->overdue())
                <x-chip type="default" variant="secondary" size="sm" title="{{ __('staff.due.was', ['when' => $item->dueAt->format('d.m.Y H:i')]) }}">{{ $deadline }}</x-chip>
            @endif
        </div>
        <p class="staff__meta staff-item__meta">
            @if ($item->at)
                <time datetime="{{ $item->at->format(DATE_ATOM) }}" title="{{ $item->at->format('d.m.Y H:i') }}">{{ carbon($item->at)->diffForHumans() }}</time>
            @endif
            @foreach (array_filter([$item->author ? __('staff.item.from', ['author' => $item->author]) : ($item->object ?: null), $item->state && !$loud ? __($item->state) : null]) as $part)
                <span>{{ $part }}</span>
            @endforeach
            @if ($deadline !== null && !$item->overdue())
                <span title="{{ $item->dueAt->format('d.m.Y H:i') }}">{{ $deadline }}</span>
            @endif
        </p>
    </header>

    @if ($panel !== null)
        @include('flute::partials.staff.strip', ['large' => false])
    @elseif ($item->playerId !== null)
        <p class="staff__note">@t('staff.player.missing')</p>
    @elseif ($author !== null)
        @include('flute::partials.staff.author')
    @endif

    @include('flute::partials.staff.tabs', ['lead' => false, 'tabs' => array_keys(array_filter([
        'record' => $hasRecord,
        'player' => $panel !== null,
        'notes' => $notes !== null,
        'history' => $history !== null,
    ]))])
</article>

<footer class="staff__actions">
    @if ($queue !== null)
        @php
            $claimAction = match (true) {
                $claim === null => \Flute\Core\Moderation\InboxClaims::TAKE,
                $claim['mine'] => \Flute\Core\Moderation\InboxClaims::RELEASE,
                default => \Flute\Core\Moderation\InboxClaims::TAKE_OVER,
            };
        @endphp
        @php
            $claimLabel = __(\Flute\Core\Moderation\InboxClaims::action($claimAction)->label);
            $echoed = in_array($claimLabel, array_map(static fn ($action) => __($action->label), $actions), true);
        @endphp
        <p class="staff__claim">
            @if ($claim !== null && !$claim['mine'])
                <x-avatar size="sm" :src="$claim['src']" alt="" :fallback="mb_strtoupper(mb_substr($claim['name'], 0, 1))" />
            @endif
            <span class="staff__claim-text">{{ match (true) {
                $claim === null => __('staff.claim.nobody'),
                $claim['mine'] => __('staff.claim.mine'),
                default => __('staff.claim.theirs', ['name' => $claim['name']]),
            } }}</span>
            {{-- Id differs per state so the page swap replaces the button instead of patching it. --}}
            @if (!$echoed)
                <button type="button" class="staff__quiet" id="staff-claim-{{ str_replace('.', '-', $claimAction) }}" data-wire-surface="{{ $surface }}" data-wire-action="{{ $claimAction }}"
                    data-wire-param-source="{{ $own['source'] }}" data-wire-param-item="{{ $own['item'] }}"
                    @if ($claim === null) title="{{ __('staff.claim.hint') }}" @endif>{{ $claimLabel }}</button>
            @endif
        </p>
    @endif
    <x-quick-actions :surface="$surface" :actions="array_slice($actions, 0, 2)" :params="$params" :lead="$origin !== null" size="md" />
    <x-dropdown id="staff-item-more" :label="__('staff.more')" placement="top-start" class="button--ghost">
        @foreach (array_slice($actions, 2) as $action)
            @include('ui::partials.quick-action', ['class' => 'menu-item menu-item--' . ($action->variant === 'danger' ? 'danger' : 'default'), 'role' => 'menuitem'])
        @endforeach
        @if (count($actions) > 2)
            <x-separator class="staff__menu-rule" />
        @endif
        @if ($panel !== null)
            @include('flute::partials.staff.player-links')
            <x-separator class="staff__menu-rule" />
        @endif
        <button type="button" class="menu-item menu-item--default" role="menuitem" data-staff-copy="{{ $link }}" data-staff-copied="{{ __('staff.link_copied') }}">
            <x-icon path="sl.linear.link" aria-hidden="true" /><span>@t('staff.copy_link')</span>
        </button>
    </x-dropdown>
</footer>
