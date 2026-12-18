<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // --- 0. desasignar todos los permisos a los roles ---
        Role::all()->each(function ($role) {
            $role->syncPermissions([]);
        });
        
        // --- 1. CREAR PERMISOS GLOBALES ---
        $permissionsList = [
            // === PERMISOS DE SISTEMA Y ADMINISTRACIÓN ===
            'gestionar usuarios',                       // CRUD de usuarios
            'gestionar roles y permisos',             // Asignar roles a usuarios, crear/editar roles/permisos
            'ver dashboard administrativo',           // Acceso a estadísticas y métricas del sistema
            'gestionar configuracion sistema',       // Configuraciones globales
        ];

        foreach ($permissionsList as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // --- 2. CREAR ROLES (Solo estáticos) ---
        $superAdminRole = Role::firstOrCreate(['name' => 'Super Admin']);
        $docenteRole = Role::firstOrCreate(['name' => 'Docente']);

        // --- 3. ASIGNAR PERMISOS A ROLES ---
        // Super Admin: Tiene todos los permisos implícitamente por el Gate::before.
        // También se asignan explícitamente para claridad y respaldo
        $superAdminRole->givePermissionTo(Permission::all());

        // Docente no necesita permisos globales estáticos.
        // Toda su autorización ahora es contextual (ContextualAuth).
    }
}
