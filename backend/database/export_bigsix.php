<?php

// Build from this checkout's migrations and seeder, never from application data.
// Usage: php backend/database/export_bigsix.php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;

$target = 'sql_bigsix_ttcn';
$quote = fn ($name) => '`' . str_replace('`', '``', $name) . '`';
$config = config('database.connections.mysql');
// Connect to the server without selecting or reading any existing application DB.
$config['database'] = null;
$config['url'] = null;
config(['database.connections.bigsix_builder' => $config]);
$server = DB::connection('bigsix_builder')->getPdo();
$temporary = 'ttcn_schema_' . bin2hex(random_bytes(6));
$importTest = 'ttcn_import_' . bin2hex(random_bytes(6));
$created = [];
try {
    foreach ([$temporary, $importTest] as $name) {
        $server->exec('CREATE DATABASE ' . $quote($name) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $created[] = $name;
    }
    $config['database'] = $temporary;
    config(['database.connections.bigsix_schema' => $config, 'database.default' => 'bigsix_schema']);
    if (Artisan::call('migrate', ['--database' => 'bigsix_schema', '--force' => true]) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
    if (Artisan::call('db:seed', ['--database' => 'bigsix_schema', '--force' => true]) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
    $pdo = DB::connection('bigsix_schema')->getPdo();
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $sql = "-- BigSix TTCN - clean installation schema\n"
        . "-- Generated exclusively from backend/database/migrations and DatabaseSeeder.\n"
        . "-- No data or schema copied from an existing application database.\n"
        . "-- Includes 3 development accounts from DatabaseSeeder; password: password.\n"
        . "-- Import into an EMPTY database; existing tables are never dropped.\n"
        . "SET NAMES utf8mb4;\nCREATE DATABASE IF NOT EXISTS `sql_bigsix_ttcn` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
        . "USE `sql_bigsix_ttcn`;\n";
    // Dependency order keeps foreign-key checks enabled during installation.
    $ordered = ['migrations', 'users', 'rooms', 'bookings', 'personal_access_tokens', 'password_reset_tokens', 'pending_registrations', 'owner_registration_requests'];
    if (array_diff($tables, $ordered) || array_diff($ordered, $tables)) {
        throw new RuntimeException('Update the table dependency order for the current migrations.');
    }
    foreach ($ordered as $table) {
        $ddl = $pdo->query('SHOW CREATE TABLE ' . $quote($table))->fetch(PDO::FETCH_NUM)[1];
        $sql .= "\n-- Table: " . $table . "\n" . $ddl . ";\n";
    }
    $sql .= "\nSTART TRANSACTION;\n";
    foreach (['migrations', 'users'] as $table) {
        foreach ($pdo->query('SELECT * FROM ' . $quote($table) . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $columns = implode(', ', array_map($quote, array_keys($row)));
            $values = implode(', ', array_map(fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), array_values($row)));
            $sql .= 'INSERT INTO ' . $quote($table) . ' (' . $columns . ') VALUES (' . $values . ");\n";
        }
    }
    $sql .= "COMMIT;\n";
    // Actually import the resulting file into another isolated empty database.
    $server->exec(str_replace('`' . $target . '`', $quote($importTest), $sql));
    $config['database'] = $importTest;
    config(['database.connections.bigsix_import' => $config, 'database.default' => 'bigsix_import']);
    $import = DB::connection('bigsix_import')->getPdo();
    if ((int) $import->query('SELECT COUNT(*) FROM users')->fetchColumn() !== 3 ||
        (int) $import->query('SELECT COUNT(*) FROM migrations')->fetchColumn() !== (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn()) {
        throw new RuntimeException('Import verification failed: users=' . $import->query('SELECT COUNT(*) FROM users')->fetchColumn() . ', migrations=' . $import->query('SELECT COUNT(*) FROM migrations')->fetchColumn() . ', local files=' . count(glob(__DIR__ . '/migrations/*.php')));
    }
    foreach (App\Models\User::all() as $user) {
        if (!Illuminate\Support\Facades\Hash::check('password', $user->password)) {
            throw new RuntimeException('Seed account password verification failed.');
        }
    }
    // Exercise the actual Eloquent relationships using a transaction that is rolled back.
    DB::beginTransaction();
    try {
        $owner = App\Models\User::where('role', 'saler')->firstOrFail();
        $tenant = App\Models\User::where('role', 'user')->firstOrFail();
        $room = App\Models\Room::create(['title' => 'Ki?m tra Unicode ti?ng Vi?t', 'description' => 'Schema check', 'address' => 'Test', 'city' => 'Test', 'district' => 'Test', 'price' => 3500000, 'area' => 25, 'capacity' => 2, 'owner_id' => $owner->id, 'utilities' => ['wifi'], 'images' => [], 'latitude' => 10.8231, 'longitude' => 106.6297]);
        $booking = App\Models\Booking::create(['room_id' => $room->id, 'user_id' => $tenant->id, 'start_date' => date('Y-m-d'), 'total_price' => $room->price, 'status' => 'pending']);
        $request = App\Models\OwnerRegistrationRequest::create(['user_id' => $tenant->id, 'request_type' => 'landlord', 'id_number' => 'TEST-ONLY', 'status' => 'pending']);
        if ($booking->room->owner->id !== $owner->id || $request->user->id !== $tenant->id || $room->fresh()->title !== 'Ki?m tra Unicode ti?ng Vi?t') {
            throw new RuntimeException('Relationship or Unicode verification failed.');
        }
    } finally {
        DB::rollBack();
    }
    if (Artisan::call('migrate', ['--database' => 'bigsix_import', '--force' => true]) !== 0 || !str_contains(Artisan::output(), 'Nothing to migrate')) {
        throw new RuntimeException('Migration history verification failed.');
    }
    file_put_contents(__DIR__ . '/../../sql_bigsix_ttcn.sql', $sql);
    echo 'Built and verified: ' . count($tables) . ' tables, ' . $import->query('SELECT COUNT(*) FROM migrations')->fetchColumn() . ' migrations (including Sanctum), 3 seed accounts.' . PHP_EOL;
    echo 'Import, passwords, Unicode, relationships and migrate-after-import: OK.' . PHP_EOL;
} finally {
    // These names are random and were created exclusively by this invocation.
    foreach ($created as $name) {
        $server->exec('DROP DATABASE ' . $quote($name));
    }
}
