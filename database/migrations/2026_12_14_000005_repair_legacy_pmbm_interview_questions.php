<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('pmbm_interview_questions')
            || ! Schema::hasTable('pmbm_periods')) {
            return;
        }

        $isLegacySchema = Schema::hasColumn('pmbm_interview_questions', 'code')
            && Schema::hasColumn('pmbm_interview_questions', 'active')
            && ! Schema::hasColumn('pmbm_interview_questions', 'audience');

        if (! Schema::hasColumn('pmbm_interview_questions', 'pmbm_period_id')) {
            Schema::table('pmbm_interview_questions', function (Blueprint $table): void {
                $table->foreignId('pmbm_period_id')
                    ->nullable()
                    ->constrained('pmbm_periods')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('pmbm_interview_questions', 'audience')) {
            Schema::table('pmbm_interview_questions', function (Blueprint $table): void {
                $table->string('audience', 20)->default('parent');
            });
        }

        if (! Schema::hasColumn('pmbm_interview_questions', 'is_active')) {
            Schema::table('pmbm_interview_questions', function (Blueprint $table): void {
                $table->boolean('is_active')->default(true);
            });
        }

        if ($isLegacySchema) {
            if (Schema::hasColumn('pmbm_interview_questions', 'code')) {
                Schema::table('pmbm_interview_questions', function (Blueprint $table): void {
                    $table->string('code')->nullable()->change();
                });
            }

            if (Schema::hasColumn('pmbm_interview_questions', 'active')) {
                DB::table('pmbm_interview_questions')
                    ->update(['is_active' => DB::raw('active')]);
            }

            $periods = DB::table('pmbm_periods')->orderBy('id')->get(['id']);
            if ($periods->isEmpty()) {
                return;
            }

            $primaryPeriodId = $periods->first()->id;
            DB::table('pmbm_interview_questions')
                ->whereNull('pmbm_period_id')
                ->update(['pmbm_period_id' => $primaryPeriodId]);

            $legacyQuestions = DB::table('pmbm_interview_questions')
                ->where('pmbm_period_id', $primaryPeriodId)
                ->orderBy('id')
                ->get();

            foreach ($periods->skip(1) as $period) {
                foreach ($legacyQuestions as $question) {
                    $alreadyLinked = DB::table('pmbm_interview_questions')
                        ->where('pmbm_period_id', $period->id)
                        ->where('audience', 'parent')
                        ->where('question', $question->question)
                        ->exists();

                    if ($alreadyLinked) {
                        continue;
                    }

                    $attributes = [
                        'code' => null,
                        'pmbm_period_id' => $period->id,
                        'audience' => 'parent',
                        'question' => $question->question,
                        'type' => $this->value($question, 'type'),
                        'options' => $this->value($question, 'options'),
                        'required' => $this->value($question, 'required', false),
                        'active' => $this->value($question, 'active', true),
                        'is_active' => $this->value($question, 'active', true),
                        'sort_order' => $this->value($question, 'sort_order', 0),
                        'created_at' => $this->value($question, 'created_at') ?: now(),
                        'updated_at' => $this->value($question, 'updated_at') ?: now(),
                    ];
                    $attributes = array_filter(
                        $attributes,
                        fn ($value, $column) => Schema::hasColumn('pmbm_interview_questions', $column),
                        ARRAY_FILTER_USE_BOTH,
                    );

                    DB::table('pmbm_interview_questions')->insert($attributes);
                }
            }
        }
    }

    private function value(?object $row, string $column, mixed $default = null): mixed
    {
        return $row !== null && property_exists($row, $column) ? $row->{$column} : $default;
    }

    public function down(): void
    {
        // Keep migrated interview questions and period links during rollback.
    }
};
