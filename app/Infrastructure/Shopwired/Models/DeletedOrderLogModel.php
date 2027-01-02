<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $external_id ShopWired order ID
 */
final class DeletedOrderLogModel extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'shopwired.deleted_orders';

    protected $primaryKey = 'external_id';

    protected $guarded = [];
}
