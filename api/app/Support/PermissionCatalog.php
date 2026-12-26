<?php

namespace App\Support;

use App\Models\Permission;

class PermissionCatalog
{
    public static function all(): array
    {
        return [
            ['key' => 'dashboard.view', 'group' => 'Desk', 'label' => 'Dashboard'],
            ['key' => 'members.view', 'group' => 'Members', 'label' => 'View members'],
            ['key' => 'members.manage', 'group' => 'Members', 'label' => 'Manage members'],
            ['key' => 'packages.view', 'group' => 'Packages', 'label' => 'View packages'],
            ['key' => 'packages.manage', 'group' => 'Packages', 'label' => 'Manage packages'],
            ['key' => 'fees.view', 'group' => 'Fees', 'label' => 'View fees'],
            ['key' => 'fees.manage', 'group' => 'Fees', 'label' => 'Collect fees'],
            ['key' => 'visitors.view', 'group' => 'Visitors', 'label' => 'View visitors'],
            ['key' => 'visitors.manage', 'group' => 'Visitors', 'label' => 'Manage visitors'],
            ['key' => 'enquiries.view', 'group' => 'Enquiries', 'label' => 'View enquiries'],
            ['key' => 'enquiries.manage', 'group' => 'Enquiries', 'label' => 'Manage enquiries'],
            ['key' => 'requests.view', 'group' => 'Requests', 'label' => 'View requests'],
            ['key' => 'requests.manage', 'group' => 'Requests', 'label' => 'Approve requests'],
            ['key' => 'attendance.view', 'group' => 'Attendance', 'label' => 'View attendance'],
            ['key' => 'attendance.manage', 'group' => 'Attendance', 'label' => 'Mark attendance'],
            ['key' => 'users.view', 'group' => 'Staff', 'label' => 'View staff'],
            ['key' => 'users.manage', 'group' => 'Staff', 'label' => 'Manage staff'],
            ['key' => 'roles.manage', 'group' => 'Staff', 'label' => 'Manage roles'],
            ['key' => 'settings.manage', 'group' => 'Settings', 'label' => 'Gym settings'],
            ['key' => 'reports.view', 'group' => 'Reports', 'label' => 'Reports'],
            ['key' => 'petty.view', 'group' => 'Petty cash', 'label' => 'View petty cash'],
            ['key' => 'petty.manage', 'group' => 'Petty cash', 'label' => 'Manage petty cash'],
            ['key' => 'services.view', 'group' => 'Training', 'label' => 'View services'],
            ['key' => 'services.manage', 'group' => 'Training', 'label' => 'Manage services'],
            ['key' => 'sessions.view', 'group' => 'Training', 'label' => 'View sessions'],
            ['key' => 'sessions.manage', 'group' => 'Training', 'label' => 'Manage sessions'],
            ['key' => 'devices.manage', 'group' => 'Devices', 'label' => 'Access devices'],
            ['key' => 'import.manage', 'group' => 'Data', 'label' => 'Import and export'],
            ['key' => 'activity.view', 'group' => 'Data', 'label' => 'Activity log'],
        ];
    }

    public static function keys(): array
    {
        return array_column(self::all(), 'key');
    }

    public static function templates(): array
    {
        $all = self::keys();

        return [
            'admin' => [
                'name' => 'Admin',
                'sees_all_branches' => true,
                'description' => 'Full gym access',
                'permissions' => $all,
            ],
            'operator' => [
                'name' => 'Operator',
                'sees_all_branches' => false,
                'description' => 'Front desk: members, fees, visitors, attendance',
                'permissions' => [
                    'dashboard.view', 'members.view', 'members.manage', 'packages.view',
                    'fees.view', 'fees.manage', 'visitors.view', 'visitors.manage',
                    'enquiries.view', 'enquiries.manage', 'requests.view', 'requests.manage',
                    'attendance.view', 'attendance.manage', 'reports.view', 'services.view',
                    'sessions.view', 'activity.view',
                ],
            ],
            'trainer' => [
                'name' => 'Trainer',
                'sees_all_branches' => false,
                'description' => 'Sessions, assigned members, attendance',
                'permissions' => [
                    'dashboard.view', 'members.view', 'attendance.view', 'services.view',
                    'sessions.view', 'sessions.manage', 'reports.view',
                ],
            ],
        ];
    }

    public static function sync(): void
    {
        foreach (self::all() as $row) {
            Permission::query()->updateOrCreate(
                ['key' => $row['key']],
                ['group_name' => $row['group'], 'label' => $row['label']],
            );
        }
    }
}
