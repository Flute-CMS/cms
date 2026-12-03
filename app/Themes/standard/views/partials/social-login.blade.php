@php
    $variant = $variant ?? 'grid';
    $socials = social()->getAll();
    $count = count($socials);
@endphp

@if (!empty($socials))
    <div class="auth__socials auth__socials--{{ $variant }}" data-count="{{ $count }}">
        @foreach ($socials as $key => $item)
            @php
                $provider = $item['entity']->key;
                $title = mb_convert_case($provider, MB_CASE_TITLE);
            @endphp
            <a href="{{ url('social/' . $key) }}?popup=1"
               data-connect="{{ url('social/' . $key) }}?popup=1"
               data-provider="{{ mb_strtolower($provider) }}"
               hx-boost="false"
               @if ($variant === 'icons')
                   aria-label="{{ __('auth.social.continue_with', [':social' => $title]) }}"
               @endif
               @if ($variant !== 'stack')
                   data-tooltip="{{ __('auth.social.continue_with', [':social' => $title]) }}"
                   data-tooltip-conf="top"
               @endif
               class="auth__socials-item">
                <x-icon :path="$item['entity']->icon" />
                <span>
                    @if ($variant === 'stack')
                        {{ __('auth.social.continue_with', [':social' => $title]) }}
                    @else
                        {{ $title }}
                    @endif
                </span>
            </a>
        @endforeach
    </div>
@endif
