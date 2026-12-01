<div class="layer" id="layer-mods">
    <div class="mods">
        <p class="guide__over">{{ __('install.key.mods_title') }}</p>
        <div class="mods__grid" id="mods-list"></div>
        <p class="mods__cap" id="mods-cap" data-wait="{{ __('install.key.mods_wait') }}" data-ready="{{ __('install.key.mods_lead') }}" data-none="{{ __('install.key.mods_none') }}" data-later="{{ __('install.key.mods_later') }}">{{ __('install.key.mods_wait') }}</p>
    </div>
</div>
<div class="layer" id="layer-server">
    <div class="srv" id="srv">
        <img id="srv-cover" alt="">
        <div class="srv__body">
            <b id="srv-name" data-wait="{{ __('install.server.card_wait') }}">{{ __('install.server.card_wait') }}</b>
            <div class="srv__facts">
                <div><small>{{ __('install.server.map') }}</small><span id="srv-map">—</span></div>
                <div><small>{{ __('install.server.players') }}</small><span id="srv-players">—</span></div>
                <div><small>{{ __('install.server.address') }}</small><span id="srv-addr">—</span></div>
            </div>
            <i class="srv__bar"><i id="srv-fill"></i></i>
        </div>
    </div>
</div>
