<?php

namespace App\Modules\Operations\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class LeaveAccount extends Model
{
    protected $table = 'hr_leave_accounts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'policy_id' => 'integer', 'balance_minutes' => 'integer', 'reserved_minutes' => 'integer'];
    }

    public function policy()
    {
        return $this->belongsTo(LeavePolicy::class, 'policy_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
