<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorageConnection extends Model
{
    protected $fillable = [
        'owner_id',
        'google_email',
        'folder_id',
        'refresh_token',
        'scopes',
        'status',
        'connected_at',
        'last_synced_at',
    ];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'connected_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
