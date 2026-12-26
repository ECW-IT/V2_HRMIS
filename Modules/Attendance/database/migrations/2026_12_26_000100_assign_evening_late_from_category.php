<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('
            UPDATE employment_time_profiles AS p
            INNER JOIN employments AS e ON e.id = p.employment_id
            LEFT JOIN employee_categories AS c ON c.id = e.employee_category_id
            SET p.evening_late = COALESCE(c.evening_late, 1)
            WHERE p.evening_late IS NULL
        ');
    }

    public function down(): void
    {
        // Assigned Early values stay on the individual profiles.
    }
};
