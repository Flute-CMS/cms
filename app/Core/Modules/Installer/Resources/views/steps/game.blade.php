<section class="step" data-step="game">
    <h1>{{ __('install.game.title') }}</h1>
    <p class="lead">{{ __('install.game.lead') }}</p>

    @if ($starters === [])
        <p class="note">{{ __('install.game.none') }}</p>
    @else
        <div class="shelf" id="games">
            @foreach ($starters as $i => $row)
                <label class="game {{ $row['cover'] ? '' : 'game--plain' }}">
                    <input type="radio" name="starter" value="{{ $row['key'] }}" @checked($i === 0)>
                    @if ($row['cover'])
                        <img src="@asset($row['cover'])" alt="" loading="lazy">
                    @else
                        <x-icon path="sl.linear.widget" />
                    @endif
                    <span class="game__tick"><x-icon path="sl.linear.check-read" /></span>
                    <span class="game__name">{{ $row['label'] }}</span>
                </label>
            @endforeach
        </div>
        <p class="note note--after" id="game-hint"></p>
    @endif

    <div class="actions">
        <button class="btn btn--quiet" type="button" data-back>{{ __('install.common.back') }}</button>
        <button class="btn" type="button" data-next>{{ __('install.common.next') }}<x-icon path="sl.linear.arrow-right" /></button>
    </div>
</section>
