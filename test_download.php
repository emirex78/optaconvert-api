<?php

// Bootstrap Laravel
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

try {
    echo "USERS COUNT: " . DB::table('users')->count() . "\n";
    echo "CONVERSIONS COUNT: " . DB::table('conversions')->count() . "\n";
    echo "JOBS COUNT: " . DB::table('jobs')->count() . "\n";
} catch (\Exception $e) {
    echo "DB ERROR: " . $e->getMessage() . "\n";
}
