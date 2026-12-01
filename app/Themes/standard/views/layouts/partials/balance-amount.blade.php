{{-- The balance in the header. A partial answer carries it out of band (`$oob`): the header itself is not sent again.
     `flute:balance` (a credit in this tab) fetches it again on its own. --}}
<span id="navbar-balance" class="navbar__wallet-amount" data-odometer="balance" hx-get="{{ url(route('header.balance')) }}" hx-trigger="flute:balance from:body" hx-target="this" hx-swap="outerHTML" @if ($oob ?? false) hx-swap-oob="true" @endif>{{ number_format((float) user()->getCurrentUser()->balance, 0, '.', ' ') }}&nbsp;{{ config('lk.currency_view') }}</span>
