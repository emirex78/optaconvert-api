<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use App\Models\Conversion;
use Illuminate\Support\Facades\Storage;

#[Signature('conversions:cleanup')]
#[Description('Delete conversions and files older than 24 hours')]
class CleanupConversions extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $conversions = Conversion::where('created_at', '<', now()->subHours(24))->get();

        foreach ($conversions as $conversion) {
            if ($conversion->original_path) {
                Storage::disk('local')->delete($conversion->original_path);
            }
            if ($conversion->converted_path) {
                Storage::disk('public')->delete($conversion->converted_path);
            }
            $conversion->delete();
        }

        $this->info('Cleaned up ' . $conversions->count() . ' conversions.');
    }
}
