@php /** @var list<array<string,mixed>> $rows */ @endphp
@php /** @var string $metric */ @endphp
<h3>{{ $title }}</h3>
<table>
    <thead>
    <tr><th>Function</th><th class="font-normal">Calls</th><th class="font-normal">Self</th><th class="font-normal">Self %</th><th class="font-normal">Incl.</th></tr>
    </thead>
    <tbody>
    @foreach ($rows as $row)
        <tr>
            <td title="{{ $row['function'] }}">{{ \Flute\Core\Debug\Profiler\Stack\StackSummary::shorten((string) $row['function']) }}</td>
            <td class="font-normal">{{ number_format((int) ($row['calls'] ?? 0)) }}</td>
            <td class="font-normal">{{ number_format((float) ($row['self'] ?? 0) / 1000, 2) }} ms</td>
            <td class="font-normal">{{ (float) ($row['self_pct'] ?? 0) }}%</td>
            <td class="font-normal">{{ number_format((float) ($row['inclusive'] ?? 0) / 1000, 2) }} ms</td>
        </tr>
    @endforeach
    </tbody>
</table>
