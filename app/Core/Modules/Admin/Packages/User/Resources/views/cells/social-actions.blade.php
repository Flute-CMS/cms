@php
    /** @var array $row */
    $hidden = !empty($row['hidden']);
@endphp
<x-admin::more-menu :quiet="true" :items="[
    [
        'label' => $hidden ? 'admin-users.buttons.show' : 'admin-users.buttons.hide',
        'icon' => $hidden ? 'sl.linear.eye' : 'sl.linear.eye-closed',
        'action' => 'toggleUserSocial',
        'rowId' => $row['userId'],
        'params' => ['networkId' => $row['id']],
    ],
    [
        'label' => 'admin-users.buttons.delete_social',
        'icon' => 'sl.linear.trash-bin-trash',
        'action' => 'deleteUserSocial',
        'rowId' => $row['userId'],
        'params' => ['networkId' => $row['id']],
        'confirm' => 'admin-users.confirms.delete_social_network',
        'danger' => true,
    ],
]" />
