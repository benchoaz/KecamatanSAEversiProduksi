<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CommodityPrice extends Model
{
    use HasFactory;

    public const SOURCE_SISKAPERBAPO = 'siskaperbapo';

    public const SOURCE_BAPANAS = 'bapanas';

    public const SOURCE_MANUAL = 'manual_kecamatan';

    public const TREND_UP = 'up';

    public const TREND_DOWN = 'down';

    public const TREND_FLAT = 'flat';

    protected $fillable = [
        'area_code',
        'area_name',
        'market_code',
        'market_name',
        'commodity_slug',
        'commodity_name',
        'category',
        'unit',
        'is_featured',
        'sort_order',
        'price_yesterday',
        'price_today',
        'change_amount',
        'change_percent',
        'trend',
        'effective_date',
        'source',
        'notes',
        'updated_by',
        'fetched_at',
    ];

    protected $casts = [
        'is_featured' => 'boolean',
        'sort_order' => 'integer',
        'price_yesterday' => 'integer',
        'price_today' => 'integer',
        'change_amount' => 'integer',
        'change_percent' => 'float',
        'effective_date' => 'date',
        'fetched_at' => 'datetime',
    ];

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
