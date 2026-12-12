<?php

namespace App\Modules\Sales\Models;

use App\Core\ExternalParties\Models\ExternalContact;
use App\Core\ExternalParties\Models\ExternalOrganization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $table = 'sales_customers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['department_id' => 'integer', 'external_organization_id' => 'integer', 'external_contact_id' => 'integer', 'owner_id' => 'integer', 'is_active' => 'boolean'];
    }

    public function organization()
    {
        return $this->belongsTo(ExternalOrganization::class, 'external_organization_id');
    }

    public function contact()
    {
        return $this->belongsTo(ExternalContact::class, 'external_contact_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function documents()
    {
        return $this->hasMany(SalesDocument::class, 'customer_id');
    }

    public function activities()
    {
        return $this->hasMany(Activity::class, 'customer_id');
    }

    public function opportunities()
    {
        return $this->hasMany(Opportunity::class, 'customer_id');
    }
}
