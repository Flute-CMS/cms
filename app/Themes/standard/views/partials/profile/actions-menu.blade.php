{{-- Computed when the «…» opens, not with the page. Primary actions first. --}}
@php
    // The same rules as the profile header (`header.blade.php`).
    $isSelf = user()->isLoggedIn() && user()->id === $user->id;
    $canManage = user()->isLoggedIn() && !$isSelf && user()->can('admin.users') && user()->can($user);
    $adminMenu = $canManage && !$user->isTemporary();
    $canTransfer = !$isSelf && user()->isLoggedIn() && !$user->isTemporary()
        && \Flute\Core\Modules\Payments\Services\BalanceTransferService::enabled();
    $foldedActions = array_column(app(\Flute\Core\Modules\Profile\UserCard::class)->actions($user, user()->getCurrentUser()), 'action');
    usort($foldedActions, static fn ($a, $b) => $a->secondary <=> $b->secondary);
@endphp
@if ($adminMenu)
    @include('flute::partials.profile.admin-menu-items', ['user' => $user, 'canTransfer' => $canTransfer, 'foldedActions' => $foldedActions])
@else
    @includeWhen($canTransfer, 'flute::partials.wallet.transfer-menu-item', ['user' => $user])
    @include('flute::partials.profile.folded-actions', ['user' => $user, 'divider' => $canTransfer, 'foldedActions' => $foldedActions])
@endif
