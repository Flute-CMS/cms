<input type="hidden" name="view" value="{{ $view }}">
<input type="hidden" name="source" value="{{ ($source ?? $list)?->key() }}">
@if (in_array('sort', $keep, true) && $newest)
    <input type="hidden" name="sort" value="new">
@endif
@if (in_array('q', $keep, true) && $query !== '')
    <input type="hidden" name="q" value="{{ $query }}">
@endif
@if (in_array('f', $keep, true))
    @foreach ($chosen as $key => $value)
        <input type="hidden" name="f[{{ $key }}]" value="{{ $value }}">
    @endforeach
@endif
@if (in_array('only', $keep, true))
    @foreach ($narrow as $one)
        <input type="hidden" name="only[{{ $one }}]" value="1">
    @endforeach
@endif
@if (in_array('claims', $keep, true) && $everyones)
    <input type="hidden" name="claims" value="all">
@endif
