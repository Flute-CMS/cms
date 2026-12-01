@php
    /** @var string $siteUrl */
    /** @var string $token */
    /** @var string $mod the server's game: its plugin's console command, or the config lines when it has none */
    /** @var ?bool $config force the config lines (a game the list does not know) */
    $lines = empty($config) ? \Flute\Admin\Packages\Server\Support\LinkPluginCatalog::commands((string) ($mod ?? ''), $siteUrl, $token) : [];
    if ($lines === []) {
        $lines = ['' => "url = \"{$siteUrl}\"\ntoken = \"{$token}\""];
    }
    $labelled = count($lines) > 1;
@endphp
<div class="flute-link-setup">
    @foreach ($lines as $platform => $line)
        <div class="flute-link-setup__row">
            @if($labelled)
                <span class="flute-link-setup__label">{{ $platform }}</span>
            @endif
            <div class="flute-link-setup__block">
                <code class="flute-link-setup__code">{{ $line }}</code>
                <button type="button" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small flute-link-setup__copy"
                    data-copy-text="{{ $line }}" data-tooltip="{{ __('admin-server.connect.token_copy') }}"
                    aria-label="{{ __('admin-server.connect.token_copy') }}">
                    <x-icon path="sl.linear.copy" />
                </button>
            </div>
        </div>
    @endforeach
</div>
