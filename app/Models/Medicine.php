<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Medicine extends Model
{
    protected $fillable = [
        'scientific_name_id',
        'trade_name',
        'manufacturer_name',
        'barcode',
        'selling_price',
        'type',
        'dose' ,
        'quantity'
    ];


    public function scientificName()
    {
        return $this->belongsTo(ScientificName::class);
    }

    public function batches()
    {
        return $this->hasMany(Batch::class);
    }

    
}
