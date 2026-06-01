<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'original_filename' => $this->original_filename,
            'original_extension' => $this->original_extension,
            'target_extension' => $this->target_extension,
            'file_size' => $this->file_size,
            'status' => $this->status,
            'error_message' => $this->error_message,
            'options' => $this->options,
            'download_url' => $this->status === 'completed' 
                ? route('conversions.download', $this->id) 
                : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
