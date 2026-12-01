@php
    /**
     * @var \Flute\Admin\UI\Schema\Component $component
     */
    $stripItems = (array) $component->getProp('items', []);
    $stripKey = (string) ($component->getId() ?? 'strip');
    $stripSparks = (bool) $component->getProp('sparks', true);
    $stripFollows = $component->getProp('follows');
@endphp
<x-admin::spark-strip :items="$stripItems" :key="$stripKey" :sparks="$stripSparks" :follows="$stripFollows" />
