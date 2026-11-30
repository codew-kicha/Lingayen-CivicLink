<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The app now runs on Philippine time (config/app.php, APP_TIMEZONE=Asia/Manila) instead of
// Laravel's default UTC, so times show as Lingayen reads them and "today" starts at local midnight.
// Laravel stores a time as the app's clock reads it, so every time already saved under UTC is moved
// forward 8 hours to mean the same moment. Dates without a time (activity dates, expiry dates) are
// not touched. Runs once; down() moves them back.
return new class extends Migration
{
    private const HOURS = 8;

    public function up(): void
    {
        $this->shift(self::HOURS);
    }

    public function down(): void
    {
        $this->shift(-self::HOURS);
    }

    private function shift(int $hours): void
    {
        $driver = DB::getDriverName();
        $shifted = [];

        // Only this app's own database: with no schema given, Laravel lists the tables of every
        // database the account can see, and a table name found in two of them (users, sessions)
        // would be shifted here twice. Each name is shifted once in any case.
        foreach (Schema::getTables(Schema::getCurrentSchemaListing()) as $table) {
            $name = $table['name'];
            if ($name === 'migrations' || isset($shifted[$name])) {
                continue;
            }
            $shifted[$name] = true;
            foreach (Schema::getColumns($name) as $column) {
                if (! in_array(strtolower($column['type_name']), ['timestamp', 'datetime'], true)) {
                    continue;
                }
                $col = $column['name'];
                $expression = match ($driver) {
                    'sqlite' => "datetime(\"{$col}\", '".($hours >= 0 ? '+' : '')."{$hours} hours')",
                    'pgsql' => "\"{$col}\" + interval '{$hours} hours'",
                    default => "DATE_ADD(`{$col}`, INTERVAL {$hours} HOUR)",
                };
                DB::table($name)->whereNotNull($col)->update([$col => DB::raw($expression)]);
            }
        }
    }
};
