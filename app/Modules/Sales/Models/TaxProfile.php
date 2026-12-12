<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class TaxProfile extends Model
{
    protected $table = 'sales_tax_profiles';

    protected $guarded = ['id'];

    protected $hidden = ['certificate_pem', 'private_key', 'key_password'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'sender_ids' => 'array', 'inquirer_ids' => 'array', 'certificate_metadata' => 'array', 'certificate_pem' => 'encrypted', 'private_key' => 'encrypted', 'key_password' => 'encrypted'];
    }

    public function publicConfiguration(): array
    {
        return array_merge($this->only(['revision', 'memory_id', 'signer_mode', 'certificate_thumbprint', 'certificate_metadata', 'sender_ids', 'inquirer_ids']), ['has_uploaded_key' => ! empty($this->getRawOriginal('private_key'))]);
    }
}
