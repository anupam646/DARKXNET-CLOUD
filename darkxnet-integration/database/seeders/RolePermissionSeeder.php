<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'customers.view' => 'View customer accounts',
            'customers.manage' => 'Manage customer accounts',
            'plans.view' => 'View hosting plans',
            'plans.manage' => 'Manage hosting plans',
            'orders.view' => 'View orders',
            'orders.manage' => 'Manage orders',
            'billing.view' => 'View billing records',
            'billing.own.view' => 'View own billing records',
            'billing.manage' => 'Manage billing records',
            'payments.manage' => 'Manage verified payment records',
            'refunds.manage' => 'Initiate authorized refund workflows',
            'services.view' => 'View hosting services',
            'services.own.view' => 'View own hosting services',
            'services.manage' => 'Manage hosting services',
            'provisioning.manage' => 'Operate provisioning workflows',
            'nodes.view' => 'View compute nodes',
            'nodes.manage' => 'Manage compute nodes',
            'support.view' => 'View support requests',
            'support.own.view' => 'View own support requests',
            'support.manage' => 'Manage support requests',
            'profile.manage' => 'Manage own account profile',
            'settings.manage' => 'Manage platform settings',
            'audit.view' => 'View administrative audit events',
        ];

        $rolePermissions = [
            'super_admin' => array_keys($permissions),
            'admin' => array_values(array_diff(array_keys($permissions), ['settings.manage'])),
            'billing_manager' => [
                'customers.view',
                'plans.view',
                'orders.view',
                'orders.manage',
                'billing.view',
                'billing.manage',
                'payments.manage',
                'refunds.manage',
            ],
            'support_agent' => [
                'customers.view',
                'services.view',
                'support.view',
                'support.manage',
            ],
            'technical_operator' => [
                'services.view',
                'services.manage',
                'provisioning.manage',
                'nodes.view',
                'nodes.manage',
            ],
            'customer' => [
                'plans.view',
                'billing.own.view',
                'services.own.view',
                'support.own.view',
                'profile.manage',
            ],
        ];
        $roleLabels = [
            'super_admin' => 'Super Admin',
            'admin' => 'Admin',
            'billing_manager' => 'Billing Manager',
            'support_agent' => 'Support Agent',
            'technical_operator' => 'Technical Operator',
            'customer' => 'Customer',
        ];

        DB::transaction(function () use ($permissions, $rolePermissions, $roleLabels): void {
            $permissionModels = [];
            foreach ($permissions as $name => $description) {
                $permissionModels[$name] = Permission::updateOrCreate(
                    ['name' => $name],
                    ['description' => $description]
                );
            }

            foreach ($rolePermissions as $name => $permissionNames) {
                $role = Role::updateOrCreate(
                    ['name' => $name],
                    ['display_name' => $roleLabels[$name]]
                );
                $role->permissions()->sync(array_map(
                    static fn (string $permission): int => $permissionModels[$permission]->id,
                    $permissionNames
                ));
            }
        });
    }
}
