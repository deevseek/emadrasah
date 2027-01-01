<?php declare(strict_types=1); namespace App\Models\Pmbm; use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo; class PmbmStatusHistory extends Model {public $timestamps=false; protected $guarded=[]; protected function casts():array{return ['created_at'=>'datetime','updated_at'=>'datetime'];}
    public function changedBy(): BelongsTo { return $this->belongsTo(\App\Models\User::class, 'changed_by'); }
}
