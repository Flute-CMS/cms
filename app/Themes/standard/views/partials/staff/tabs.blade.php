{{-- $tabs: names in order; one name = no tab bar. Opens on the tab the previous record was left on. --}}
@php
    $open = in_array($tab, $tabs, true) ? $tab : ($tabs[0] ?? null);
    $noteTotal = $notes === null ? 0 : array_sum(array_map('count', $notes['rows']));
    $label = static fn (string $name): \Illuminate\Support\HtmlString|string => $name === 'notes'
        ? new \Illuminate\Support\HtmlString('<span>' . e(__('staff.tabs.notes')) . '<span id="staff-notes-count">' . ($noteTotal > 0 ? ' · ' . $noteTotal : '') . '</span></span>')
        : e(__('staff.tabs.' . $name));
@endphp
@if (count($tabs) > 1)
    <x-tabs name="staff-item" variant="underline" :scrollable="false" class="staff-item__tabs" data-staff-tabs>
        <x-slot:headings>
            @foreach ($tabs as $name)
                <x-tab-heading name="staff-{{ $name }}" :active="$open === $name" :label="$label($name)" data-staff-tab="{{ $name }}" />
            @endforeach
        </x-slot:headings>
        <x-tab-body>
            @foreach ($tabs as $name)
                <x-tab-content name="staff-{{ $name }}" :active="$open === $name">
                    @include('flute::partials.staff.' . $name, ['lead' => $lead ?? false])
                </x-tab-content>
            @endforeach
        </x-tab-body>
    </x-tabs>
@elseif ($open !== null)
    @include('flute::partials.staff.' . $open, ['lead' => $lead ?? false])
@endif
