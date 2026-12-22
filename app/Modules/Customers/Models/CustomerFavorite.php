<?php

namespace App\Modules\Customers\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['customer_account_id', 'variant_id'])]
class CustomerFavorite extends Model {}
