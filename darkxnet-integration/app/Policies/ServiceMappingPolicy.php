<?php

namespace App\Policies;

use App\Models\ServiceMapping;
use App\Models\User;

class ServiceMappingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('customer') || $user->can('services.view');
    }

    public function view(User $user, ServiceMapping $serviceMapping): bool
    {
        return (string) $user->getKey() === (string) $serviceMapping->user_id
            || $user->can('services.view');
    }

    public function update(User $user, ServiceMapping $serviceMapping): bool
    {
        return $user->can('services.manage');
    }
}
