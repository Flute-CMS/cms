@php
    /**
     * Schema chart card: a ChartSources entry (source) or a static chart (chart, data).
     *
     * @var \Flute\Admin\UI\Schema\Component $component
     */
    $id = $component->getId();
    $legacy = $component->getProp('chart');
    $data = $component->getProp('data');
    if ($legacy instanceof \Flute\Core\Charts\FluteChart) {
        $data = $legacy->toViz();
    }
    $card = [
        'title' => $component->getProp('title'),
        'source' => $component->getProp('source'),
        'params' => (array) $component->getProp('params', []),
        'periods' => (array) $component->getProp('periods', ['24h', '7d', '30d', '90d', 'custom']),
        'period' => $component->getProp('period'),
        'filters' => (array) $component->getProp('filters', []),
        'urlState' => (bool) $component->getProp('urlState', false),
        'chart' => (array) $component->getProp('options', []),
        'data' => is_array($data) ? $data : ['series' => []],
        'note' => $component->getProp('note'),
    ];
    if ($component->getProp('emptyText')) {
        $card['chart']['empty'] = (string) $component->getProp('emptyText');
    }
@endphp
<div @if($id) data-flute-component="{{ $id }}" @endif>
    <x-admin::chart-card :title="$card['title']" :source="$card['source']" :params="$card['params']"
        :periods="$card['periods']" :period="$card['period']" :filters="$card['filters']"
        :url-state="$card['urlState']" :chart="$card['chart']" :data="$card['data']"
        :note="$card['note']" :key="$id" />
</div>
