@foreach ($a['buttons'] as $button)
    <a @class(['site-announce__button', 'site-announce__button--' . $button['style'], $class ?? '' => isset($class)])
        href="{{ $button['url'] }}" @if ($button['newTab']) target="_blank" rel="noopener" @endif>
        @if ($button['icon'])
            <x-icon :path="$button['icon']" />
        @endif
        <span>{{ $button['label'] }}</span>
    </a>
@endforeach
