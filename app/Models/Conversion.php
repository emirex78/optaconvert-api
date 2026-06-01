<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conversion extends Model
{
    protected $fillable = [
        'user_id',
        'original_filename',
        'original_path',
        'original_extension',
        'target_extension',
        'converted_path',
        'file_size',
        'status',
        'error_message',
        'options',
    ];

    protected $casts = [
        'options' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
