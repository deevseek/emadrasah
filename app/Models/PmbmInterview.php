<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PmbmInterview extends Model { protected $guarded = []; protected function casts(): array { return ['scheduled_at' => 'datetime', 'completed_at' => 'datetime', 'answers' => 'array']; } }
