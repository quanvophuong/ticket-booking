<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tableNames = config('permission.table_names');
        $permissionsTable = (string) data_get($tableNames, 'permissions', 'permissions');
        $rolesTable = (string) data_get($tableNames, 'roles', 'roles');

        Schema::table($permissionsTable, function (Blueprint $table) {
            $table->string('module', 50)->default('general')->after('guard_name');
            $table->string('display_name', 100)->nullable()->after('module');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('display_name');

            $table->index(['guard_name', 'module', 'sort_order'], 'idx_permissions_guard_module_sort');
        });

        Schema::table($rolesTable, function (Blueprint $table) {
            $table->string('description', 255)->nullable()->after('guard_name');
            $table->boolean('is_system')->default(false)->after('description');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tableNames = config('permission.table_names');
        $permissionsTable = (string) data_get($tableNames, 'permissions', 'permissions');
        $rolesTable = (string) data_get($tableNames, 'roles', 'roles');

        Schema::table($permissionsTable, function (Blueprint $table) {
            $table->dropIndex('idx_permissions_guard_module_sort');
            $table->dropColumn(['module', 'display_name', 'sort_order']);
        });

        Schema::table($rolesTable, function (Blueprint $table) {
            $table->dropColumn(['description', 'is_system']);
        });
    }
};
