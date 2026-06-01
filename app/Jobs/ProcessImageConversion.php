<?php

namespace App\Jobs;

use App\Models\Conversion;
use App\Events\ConversionUpdated;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Intervention\Image\Laravel\Facades\Image;
use Exception;
use Throwable;

class ProcessImageConversion implements ShouldQueue
{
    use Queueable;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 300;

    /**
     * Create a new job instance.
     */
    public function __construct(public Conversion $conversion)
    {
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Log::info("Starting conversion for ID: {$this->conversion->id}");
            $this->conversion->update(['status' => 'processing']);
            ConversionUpdated::dispatch($this->conversion);

            $originalPath = Storage::disk('local')->path($this->conversion->original_path);
            Log::info("Original file path: {$originalPath}");
            $targetExtension = strtolower($this->conversion->target_extension);
            
            // Generate converted filename and path
            $convertedFilename = pathinfo($this->conversion->original_filename, PATHINFO_FILENAME) . '.' . $targetExtension;
            $convertedPath = 'conversions/' . uniqid() . '_' . $convertedFilename;

            // Load image
            Log::info("Reading image with Intervention...");
            $image = Image::decode($originalPath);

            // Apply options
            $options = $this->conversion->options ?? [];

            // 1. Resize
            if (isset($options['resize'])) {
                $width = $options['resize']['width'] ?? null;
                $height = $options['resize']['height'] ?? null;
                if ($width || $height) {
                    $image->resize($width, $height);
                }
            }

            // 2. Crop
            if (isset($options['crop'])) {
                $width = $options['crop']['width'] ?? null;
                $height = $options['crop']['height'] ?? null;
                if ($width && $height) {
                    $image->crop($width, $height);
                }
            }

            // 3. Filters
            if (isset($options['grayscale']) && $options['grayscale']) {
                $image->grayscale();
            }

            if (isset($options['blur'])) {
                $image->blur((int) $options['blur']);
            }

            if (isset($options['brightness'])) {
                $image->brightness((int) $options['brightness']);
            }

            // 4. Quality
            $quality = (int) ($options['quality'] ?? 85);

            // Encode to target format
            $encoded = match ($targetExtension) {
                'avif' => $image->encodeUsingFileExtension('avif', quality: $quality),
                'webp' => $image->encodeUsingFileExtension('webp', quality: $quality),
                'png' => $image->encodeUsingFileExtension('png'),
                'jpg', 'jpeg' => $image->encodeUsingFileExtension('jpg', quality: $quality),
                default => throw new Exception("Unsupported target format: $targetExtension"),
            };

            // Save to storage
            Log::info("Saving converted image to: {$convertedPath}");
            Storage::disk('public')->put($convertedPath, $encoded->toString());

            // Update database
            Log::info("Updating conversion record as completed.");
            $this->conversion->update([
                'status' => 'completed',
                'converted_path' => $convertedPath,
            ]);
            
            try {
                ConversionUpdated::dispatch($this->conversion);
            } catch (\Throwable $e) {
                Log::warning("Broadcasting failed for ID: {$this->conversion->id}. Error: " . $e->getMessage());
            }
            
            Log::info("Conversion completed successfully for ID: {$this->conversion->id}");

        } catch (\Throwable $e) {
            Log::error("Conversion failed for ID: {$this->conversion->id}. Error: " . $e->getMessage());
            $this->conversion->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            
            try {
                ConversionUpdated::dispatch($this->conversion);
            } catch (\Throwable $broadcastError) {
                Log::warning("Broadcasting failure notification failed for ID: {$this->conversion->id}");
            }
        }
    }
}
