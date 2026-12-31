<?php
declare(strict_types=1); namespace App\Models; use App\Models\Personnel as PersonnelModel;
use Illuminate\Database\Eloquent\Model; use Illuminate\Database\Eloquent\Relations\BelongsTo;
class PayrollDisbursement extends Model { protected $guarded=[]; protected $hidden=['bank_account_snapshot']; protected function casts():array{return ['bank_account_snapshot'=>'encrypted:array','amount'=>'decimal:2','submitted_at'=>'datetime','completed_at'=>'datetime','last_inquired_at'=>'datetime'];} public function personnel():BelongsTo{return $this->belongsTo(PersonnelModel::class,'personnel_id');}
    public function paymentBatch(){return $this->belongsTo(PayrollPaymentBatch::class,'payroll_payment_batch_id');} }
