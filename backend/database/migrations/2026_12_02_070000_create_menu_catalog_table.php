<?php

use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SYSTEM_MENUS = [
        ['Dashboard', 'dashboard', 1],
        ['Manajemen User', 'users', 2],
        ['Manajemen Menu', 'menus', 3],
    ];

    private const MENU_PERMISSIONS = [
        ['View dashboard', 'dashboard.view', 'dashboard'],
        ['View users', 'users.view', 'users'],
        ['Create users', 'users.create', 'users'],
        ['Edit users', 'users.edit', 'users'],
        ['Delete users', 'users.delete', 'users'],
        ['View menus', 'menus.view', 'menus'],
        ['Create menus', 'menus.create', 'menus'],
        ['Edit menus', 'menus.edit', 'menus'],
        ['Delete menus', 'menus.delete', 'menus'],
    ];

    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->boolean('is_system')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->timestamps();
        });

        foreach (self::SYSTEM_MENUS as [$name, $slug, $sortOrder]) {
            Menu::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'is_system' => true, 'sort_order' => $sortOrder],
            );
        }

        foreach (self::MENU_PERMISSIONS as [$name, $slug, $module]) {
            Permission::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'module' => $module],
            );
        }

        $superAdministratorRole = Role::query()->where('slug', 'super-administrator')->first();
        if ($superAdministratorRole) {
            $superAdministratorRole->permissions()->syncWithoutDetaching(
                Permission::query()->whereIn('module', ['dashboard', 'users', 'menus'])->pluck('id'),
            );
        }
    }

    public function down(): void
    {
        Permission::query()->where('module', 'menus')->delete();
        Schema::dropIfExists('menus');
    }
};
