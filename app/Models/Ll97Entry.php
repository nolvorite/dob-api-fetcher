<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One row of the LL97 Import Template.
 *
 * @property int $id
 * @property string|null $address
 * @property string $filer_role
 * @property string $bbl
 * @property string $bins
 * @property string $owner_type
 * @property string $owner_email
 * @property string $article
 * @property int $calendar_year
 * @property string $is_compliance_report_fee
 * @property string $compliance_report_type
 * @property string $article_320_selections
 * @property array<string, mixed>|null $ll97_payment_object_data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'address',
    'filer_role',
    'bbl',
    'bins',
    'owner_type',
    'owner_email',
    'article',
    'calendar_year',
    'is_compliance_report_fee',
    'compliance_report_type',
    'article_320_selections',
    'll97_payment_object_data',
])]
class Ll97Entry extends Model
{
    protected $table = 'll97_entries';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'calendar_year' => 'integer',
            'll97_payment_object_data' => 'array',
        ];
    }
}
