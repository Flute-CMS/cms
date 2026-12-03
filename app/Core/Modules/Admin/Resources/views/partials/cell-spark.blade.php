<x-admin::spark :source="$source" :params="$column->sparkParams($row)" :period="$period" :mode="$mode"
    :label="__((string) $column->getProp('label', ''))" />
