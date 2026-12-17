<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection();
        $statuses = $connection->table('warehouse_statuses');

        if ($statuses->useWritePdo()->where('id', 0)->exists()) {
            return;
        }

        $deleted = ['id' => 0, 'name' => 'Delete', 'sign' => 'DEL', 'color' => 'red'];

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $statuses->insert($deleted);

            return;
        }

        // MySQL normally treats zero in an auto-increment column as a request for a new ID.
        $originalMode = $connection->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode;
        $mode = ltrim($originalMode.',NO_AUTO_VALUE_ON_ZERO', ',');

        try {
            $connection->statement('SET SESSION sql_mode = ?', [$mode]);
            $statuses->insert($deleted);
        } finally {
            $connection->statement('SET SESSION sql_mode = ?', [$originalMode]);
        }
    }

    public function down(): void
    {
        // Keep the reference row for deleted warehouses and older application versions.
    }
};
