@php($viewer = auth('admin')->user())
<x-admin.section-nav :links="array_filter([
    'admin.admins.index' => $viewer->can('admins.view') ? __('Admins') : null,
    'admin.roles.index' => $viewer->can('roles.view') ? __('Roles') : null,
])" />
