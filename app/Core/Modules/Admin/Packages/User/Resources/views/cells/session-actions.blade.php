@php
    /** @var array $row */
@endphp
<x-admin::more-menu :quiet="true" :items="[[
    'label' => 'admin-users.buttons.terminate_session',
    'icon' => 'sl.linear.logout-2',
    'action' => 'terminateSession',
    'rowId' => $row['userId'],
    'params' => ['deviceId' => $row['id']],
    'confirm' => 'admin-users.confirms.terminate_session',
    'danger' => true,
]]" />
