<?php

namespace App\Support;

use App\Constants\Role;

/**
 * Checks the per-menu actions (VIEW / ADD / EDIT / DELETE) set in
 * Sistem → Pengaturan Akses. Super Admin can do everything.
 */
class MenuAccess
{
    public static function allows($user, string $menu, string $action): bool
    {
        if (!$user) {
            return false;
        }
        if ($user->type === Role::TYPE_SUPER_ADMIN) {
            return true;
        }

        return $user->roles->contains(function ($role) use ($menu, $action) {
            $menus = $role->access_menus;
            if (is_string($menus)) {
                $menus = json_decode($menus, true);
            }
            return collect($menus ?: [])->contains(function ($item) use ($menu, $action) {
                $item = (array) $item;
                return ($item['name'] ?? '') === $menu && in_array($action, (array) ($item['actions'] ?? []), true);
            });
        });
    }
}
