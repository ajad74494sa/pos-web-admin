<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class CustomerBusinessSummaryShare extends Model
{
    protected $table = 'customer_business_summary_shares';

    protected $guarded = ['id'];

    protected $casts = [
        'granted_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];
}
