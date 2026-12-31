<?php
declare(strict_types=1); namespace App\Models; use App\Models\User;
use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo; use Illuminate\Database\Eloquent\Relations\HasMany;
class PayrollPaymentBatch extends Model { protected $guarded=[]; protected function casts():array{return ['total_amount'=>'decimal:2','approved_at'=>'datetime','executed_at'=>'datetime','completed_at'=>'datetime'];} public function createdBy():BelongsTo{return $this->belongsTo(User::class,'created_by');}
    public function approvedBy():BelongsTo{return $this->belongsTo(User::class,'approved_by');}
    public function executedBy():BelongsTo{return $this->belongsTo(User::class,'executed_by');}
    public function disbursements():HasMany{return $this->hasMany(PayrollDisbursement::class);} }
