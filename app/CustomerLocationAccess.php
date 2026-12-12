<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerLocationAccess extends Model
{
    use SoftDeletes;

    protected $table = 'customer_location_access';

    protected $guarded = ['id'];

    protected $casts = [
        'permissions' => 'array',
        'approved_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function registry()
    {
        return $this->belongsTo(CustomerRegistry::class, 'customer_registry_id');
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function location()
    {
        return $this->belongsTo(BusinessLocation::class, 'location_id');
    }
}
