<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['events', 'orders', 'ticket_categories', 'users'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'deleted_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->softDeletes();
                });
            }
        }

        if (Schema::hasTable('orders') && ! Schema::hasColumn('orders', 'items_snapshot')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->text('items_snapshot')->nullable()->after('snap_token');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'items_snapshot')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('items_snapshot');
            });
        }

        foreach (['events', 'orders', 'ticket_categories', 'users'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'deleted_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropSoftDeletes();
                });
            }
        }
    }
};