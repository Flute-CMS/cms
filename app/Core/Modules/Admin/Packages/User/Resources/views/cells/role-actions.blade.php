@php
    /** @var array $row */
    $extendDays = (int) ($extendDays ?? 30);
    $items = [];
    if (!empty($row['manageable'])) {
        if (!empty($row['timed'])) {
            $items[] = [
                'label' => __('admin-users.roles.extend', ['count' => $extendDays]),
                'icon' => 'sl.linear.calendar-add',
                'action' => 'extendUserRole',
                'rowId' => $row['userId'],
                'params' => ['roleId' => $row['id']],
            ];
        }
        $items[] = [
            'label' => 'admin-users.roles.revoke',
            'icon' => 'sl.linear.trash-bin-trash',
            'action' => 'revokeUserRole',
            'rowId' => $row['userId'],
            'params' => ['roleId' => $row['id']],
            'confirm' => __('admin-users.roles.revoke_confirm', ['name' => $row['name']]),
            'danger' => true,
        ];
    }
@endphp
<x-admin::more-menu :quiet="true" :items="$items" />
