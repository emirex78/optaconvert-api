<?php

/**
 * Diagnostic script for Optaconvert Queue and Image Processing
 */

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;

echo "--- Optaconvert Diagnostic Tool ---\n\n";

// 1. Database Check
echo "1. Checking Database Connection...\n";
try {
    DB::connection()->getPdo();
    echo "   [OK] Database connected.\n";
} catch (\Exception $e) {
    echo "   [FAIL] Database connection failed: " . $e->getMessage() . "\n";
}

// 2. Queue Tables Check
echo "\n2. Checking Queue Tables...\n";
$tables = ['jobs', 'failed_jobs', 'job_batches'];
foreach ($tables as $table) {
    if (Schema::hasTable($table)) {
        echo "   [OK] Table '$table' exists.\n";
    } else {
        echo "   [FAIL] Table '$table' is MISSING.\n";
    }
}

// 3. Storage Check
echo "\n3. Checking Storage Disks...\n";
$disks = ['local', 'public'];
foreach ($disks as $disk) {
    try {
        Storage::disk($disk)->put('diag_test.txt', 'test');
        Storage::disk($disk)->delete('diag_test.txt');
        echo "   [OK] Disk '$disk' is writable.\n";
    } catch (\Exception $e) {
        echo "   [FAIL] Disk '$disk' error: " . $e->getMessage() . "\n";
    }
}

// 4. GD/Imagick Check
echo "\n4. Checking PHP Extensions...\n";
if (extension_loaded('gd')) {
    $info = gd_info();
    echo "   [OK] GD extension loaded (Version: {$info['GD Version']}).\n";
    echo "        WebP: " . ($info['WebP Support'] ? 'Yes' : 'No') . "\n";
    echo "        AVIF: " . (isset($info['AVIF Support']) && $info['AVIF Support'] ? 'Yes' : 'No') . "\n";
} else {
    echo "   [FAIL] GD extension is MISSING.\n";
}

if (extension_loaded('imagick')) {
    echo "   [INFO] Imagick extension loaded.\n";
} else {
    echo "   [INFO] Imagick extension is not loaded (Optional if GD is used).\n";
}

// 5. Intervention Image Check
echo "\n5. Checking Intervention Image...\n";
if (class_exists('Intervention\Image\Laravel\Facades\Image')) {
    echo "   [OK] Intervention Image Facade is available.\n";
    try {
        // Try a simple operation in memory
        $img = Image::createImage(10, 10);
        echo "   [OK] Intervention Image can create image.\n";
    } catch (\Throwable $e) {
        echo "   [FAIL] Intervention Image operation failed: " . $e->getMessage() . "\n";
    }
} else {
    echo "   [FAIL] Intervention Image Facade is NOT FOUND.\n";
}

// 6. Queue Worker Status
echo "\n6. Checking for Recent Failures...\n";
$failedCount = DB::table('failed_jobs')->where('failed_at', '>', now()->subHours(24))->count();
if ($failedCount > 0) {
    echo "   [WARNING] There are $failedCount failed jobs in the last 24 hours.\n";
    $latest = DB::table('failed_jobs')->latest('failed_at')->first();
    echo "   Latest error: " . substr($latest->exception, 0, 150) . "...\n";
} else {
    echo "   [OK] No failed jobs in the last 24 hours.\n";
}

echo "\n--- Diagnostic Complete ---\n";
