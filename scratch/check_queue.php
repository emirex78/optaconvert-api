<?php

use App\Models\Conversion;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "Checking jobs table...\n";
$jobsCount = DB::table('jobs')->count();
echo "Total pending jobs: $jobsCount\n";

echo "Checking failed_jobs table...\n";
$failedJobsCount = DB::table('failed_jobs')->count();
echo "Total failed jobs: $failedJobsCount\n";

if ($failedJobsCount > 0) {
    $failedJobs = DB::table('failed_jobs')->orderBy('failed_at', 'desc')->limit(5)->get();
    foreach ($failedJobs as $job) {
        echo "ID: {$job->id}, Connection: {$job->connection}, Queue: {$job->queue}, Failed At: {$job->failed_at}\n";
        // Optionally print exception snippet
        echo "Exception: " . substr($job->exception, 0, 200) . "...\n";
        echo "-------------------\n";
    }
}

echo "Checking latest conversions...\n";
$conversions = Conversion::orderBy('created_at', 'desc')->limit(10)->get();
foreach ($conversions as $c) {
    echo "ID: {$c->id}, Status: {$c->status}, Created: {$c->created_at}, Error: {$c->error_message}\n";
}
