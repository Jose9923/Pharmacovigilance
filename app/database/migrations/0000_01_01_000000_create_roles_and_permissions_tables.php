<?php

use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasLegacyRole = Schema::hasColumn('users', 'role');
        if ($hasLegacyRole) {
            foreach (DB::table('users')->select('id', 'role')->lazyById() as $user) {
                if (! in_array($user->role, RoleSeeder::NAMES, true)) {
                    throw new RuntimeException("El usuario {$user->id} tiene un rol desconocido. Revisa su perfil antes de migrar.");
                }
            }
        }

        if (! Schema::hasTable('roles')) {
            Schema::create('roles', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
            });
        }

        if (! Schema::hasTable('permissions')) {
            Schema::create('permissions', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
            });
        }

        if (! Schema::hasTable('role_permission')) {
            Schema::create('role_permission', function (Blueprint $table) {
                $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
                $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
                $table->primary(['role_id', 'permission_id']);
            });
        }

        (new RoleSeeder)->run();

        // En una instalación nueva, create_users crea la columna y su clave foránea.
        if (Schema::hasTable('users')) {
            $this->upgradeExistingUsers($hasLegacyRole);
        }
    }

    private function upgradeExistingUsers(bool $hasLegacyRole): void
    {
        if (! Schema::hasColumn('users', 'role_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('role_id')->default(1);
            });
        }

        $foreignKeys = collect(Schema::getForeignKeys('users'));
        if (! $foreignKeys->containsStrict('columns', ['role_id'])) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreign('role_id')->references('id')->on('roles')->restrictOnDelete();
            });
        }

        if ($hasLegacyRole) {
            foreach (RoleSeeder::NAMES as $id => $name) {
                DB::table('users')->where('role', $name)->update(['role_id' => $id]);
            }

            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('role');
            });
        }
    }

    public function down(): void
    {
        // Si users ya existía al aplicar el catálogo, restauramos sus roles de texto.
        if (Schema::hasColumn('users', 'role_id')) {
            if (! Schema::hasColumn('users', 'role')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->string('role')->default('consulta');
                });
            }

            foreach (DB::table('roles')->pluck('name', 'id') as $id => $name) {
                DB::table('users')->where('role_id', $id)->update(['role' => $name]);
            }

            Schema::table('users', function (Blueprint $table) {
                $table->dropConstrainedForeignId('role_id');
            });
        }

        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
