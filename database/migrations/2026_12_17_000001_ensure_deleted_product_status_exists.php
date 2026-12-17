<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection();
        $statuses = $connection->table('product_statuses');

        // Preserve the status ID on installations that already have a Delete status.
        if ($statuses->useWritePdo()->where('name', 'Delete')->exists()) {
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
        // Keep the reference row for deleted products and older application versions.
    }
};
