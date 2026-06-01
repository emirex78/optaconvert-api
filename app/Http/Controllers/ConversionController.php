<?php
namespace App\Http\Controllers;

use App\Models\Conversion;
use App\Jobs\ProcessImageConversion;
use App\Http\Resources\ConversionResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Exception;

class ConversionController extends Controller
{
    public function index()
    {
        $conversions = Conversion::where('user_id', auth('api')->id())
            ->latest()
            ->paginate(15);

        return ConversionResource::collection($conversions);
    }

    public function store(Request $request)
    {
        // Support both single 'image' and multiple 'images[]'
        $files = $request->hasFile('images') ? $request->file('images') : ($request->hasFile('image') ? [$request->file('image')] : []);

        if (empty($files)) {
            return response()->json(['errors' => ['image' => ['The image field is required.']]], 422);
        }

        foreach ($files as $file) {
            Log::info('Uploaded file details:', [
                'name' => $file->getClientOriginalName(),
                'client_mime' => $file->getClientMimeType(),
                'guessed_mime' => $file->getMimeType(),
                'guessed_ext' => $file->guessExtension(),
                'extension' => $file->getClientOriginalExtension(),
            ]);
        }

        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'avif', 'heif', 'heic'];
        $allowedMimeTypes = [
            'image/jpeg', 'image/png', 'image/webp', 'image/avif', 
            'image/heif', 'image/heic', 'image/x-png', 'image/pjpeg'
        ];

        $fileRule = [
            'file',
            'max:102400',
            function ($attribute, $value, $fail) use ($allowedExtensions, $allowedMimeTypes) {
                if (!$value instanceof \Illuminate\Http\UploadedFile || !$value->isValid()) {
                    return;
                }

                $extension = strtolower($value->getClientOriginalExtension() ?: $value->guessExtension());
                $mimeType = $value->getMimeType();
                $clientMimeType = $value->getClientMimeType();

                $isAllowedExtension = in_array($extension, $allowedExtensions);
                $isAllowedMime = in_array($mimeType, $allowedMimeTypes) || in_array($clientMimeType, $allowedMimeTypes);

                // If it has a binary/octet-stream mime type, but has a valid image extension, allow it
                if (($mimeType === 'application/octet-stream' || $clientMimeType === 'application/octet-stream') && $isAllowedExtension) {
                    return;
                }

                if (!$isAllowedMime && !$isAllowedExtension) {
                    $fail('The ' . $attribute . ' must be a file of type: ' . implode(', ', $allowedExtensions) . '.');
                }
            }
        ];

        $validator = Validator::make($request->all(), [
            'image' => array_merge(['nullable'], $fileRule),
            'images' => 'nullable|array|max:20',
            'images.*' => $fileRule,
            'target_format' => 'required|string|in:avif,webp,png,jpg,jpeg',
            'width' => 'nullable|integer|min:1|max:5000',
            'height' => 'nullable|integer|min:1|max:5000',
            'quality' => 'nullable|integer|min:1|max:100',
            'blur' => 'nullable|integer|min:0|max:100',
            'brightness' => 'nullable|integer|min:-100|max:100',
            'grayscale' => 'nullable|boolean',
            'crop' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            Log::info('Validation failed for user ' . auth('api')->id() . ':', $validator->errors()->toArray());
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Build options array
        $options = [];
        if ($request->filled('width') || $request->filled('height')) {
            $options['resize'] = [
                'width' => $request->integer('width') ?: null,
                'height' => $request->integer('height') ?: null,
            ];
        }
        if ($request->boolean('crop') && isset($options['resize'])) {
            $options['crop'] = $options['resize'];
            unset($options['resize']);
        }
        if ($request->filled('quality')) {
            $options['quality'] = $request->integer('quality');
        }
        if ($request->filled('blur')) {
            $options['blur'] = $request->integer('blur');
        }
        if ($request->filled('brightness')) {
            $options['brightness'] = $request->integer('brightness');
        }
        if ($request->boolean('grayscale')) {
            $options['grayscale'] = true;
        }

        $conversions = [];

        try {
            return DB::transaction(function () use ($files, $request, $options, &$conversions) {
                foreach ($files as $file) {
                    // Store the original file in private storage
                    $path = $file->store('uploads', 'local');

                    if (!$path) {
                        throw new Exception("Failed to store uploaded file: " . $file->getClientOriginalName());
                    }

                    $conversion = Conversion::create([
                        'user_id' => auth('api')->id(),
                        'original_filename' => $file->getClientOriginalName(),
                        'original_path' => $path,
                        'original_extension' => $file->getClientOriginalExtension() ?: $file->guessExtension(),
                        'target_extension' => $request->target_format,
                        'file_size' => $file->getSize(),
                        'status' => 'pending',
                        'options' => $options,
                    ]);

                    // Dispatch the processing job
                    ProcessImageConversion::dispatch($conversion)->afterCommit();
                    
                    $conversions[] = $conversion;
                }

                return ConversionResource::collection($conversions);
            });
        } catch (Exception $e) {
            Log::error("Conversion store error: " . $e->getMessage());
            return response()->json([
                'message' => 'Failed to initiate conversion.',
                'error' => config('app.debug') ? $e->getMessage() : 'An unexpected error occurred.'
            ], 500);
        }
    }

    public function downloadZip(Request $request)
    {
        $idsStr = $request->query('ids');
        $ids = [];
        if ($idsStr) {
            $ids = is_array($idsStr) ? $idsStr : explode(',', $idsStr);
        }

        $query = Conversion::where('user_id', auth('api')->id())
            ->where('status', 'completed')
            ->whereNotNull('converted_path');

        if (!empty($ids)) {
            $query->whereIn('id', $ids);
        }

        $conversions = $query->get();

        if ($conversions->isEmpty()) {
            return response()->json(['message' => 'No completed conversions found to zip.'], 400);
        }

        $zip = new \ZipArchive();
        $zipFileName = 'optaconvert_batch_' . time() . '.zip';
        
        // Ensure storage directory exists
        if (!Storage::disk('public')->exists('temp')) {
            Storage::disk('public')->makeDirectory('temp');
        }
        
        $zipPath = Storage::disk('public')->path('temp/' . $zipFileName);

        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return response()->json(['message' => 'Could not create ZIP file.'], 500);
        }

        $addedFiles = 0;
        foreach ($conversions as $conversion) {
            if (Storage::disk('public')->exists($conversion->converted_path)) {
                $filePath = Storage::disk('public')->path($conversion->converted_path);
                $originalName = pathinfo($conversion->original_filename, PATHINFO_FILENAME);
                $fileName = $originalName . '.' . $conversion->target_extension;

                // Ensure unique file name in ZIP if multiple uploads had the same name
                $baseName = $originalName;
                $counter = 1;
                while ($zip->locateName($fileName) !== false) {
                    $fileName = $baseName . '_' . $counter . '.' . $conversion->target_extension;
                    $counter++;
                }

                $zip->addFile($filePath, $fileName);
                $addedFiles++;
            }
        }

        $zip->close();

        if ($addedFiles === 0) {
            if (file_exists($zipPath)) {
                unlink($zipPath);
            }
            return response()->json(['message' => 'No files could be added to the ZIP.'], 400);
        }

        return response()->download($zipPath, $zipFileName)->deleteFileAfterSend(true);
    }

    public function show(Conversion $conversion)
    {
        if ($conversion->user_id && $conversion->user_id !== auth('api')->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return new ConversionResource($conversion);
    }

    public function download(Conversion $conversion)
    {
        if ($conversion->user_id && $conversion->user_id !== auth('api')->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($conversion->status !== 'completed' || !$conversion->converted_path) {
            return response()->json(['message' => 'File not ready or conversion failed'], 400);
        }

        if (!Storage::disk('public')->exists($conversion->converted_path)) {
            return response()->json(['message' => 'File not found in storage'], 404);
        }

        return Storage::disk('public')->download(
            $conversion->converted_path, 
            pathinfo($conversion->original_filename, PATHINFO_FILENAME) . '.' . $conversion->target_extension
        );
    }

    public function destroy(Conversion $conversion)
    {
        if ($conversion->user_id && $conversion->user_id !== auth('api')->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            if ($conversion->original_path) {
                Storage::disk('local')->delete($conversion->original_path);
            }
            if ($conversion->converted_path) {
                Storage::disk('public')->delete($conversion->converted_path);
            }

            $conversion->delete();

            return response()->json(['message' => 'Conversion deleted successfully']);
        } catch (Exception $e) {
            Log::error("Conversion delete error: " . $e->getMessage());
            return response()->json(['message' => 'Failed to delete conversion'], 500);
        }
    }
}
