<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keep the question text and max marks as they were when each answer was
 * given, so later edits to the question bank can't change the meaning of old
 * marks (9/10 silently becoming 9/5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluator_review_answers', function (Blueprint $table) {
            $table->text('question_text')->nullable()->after('question_id');
            $table->unsignedSmallInteger('max_marks')->nullable()->after('marks_awarded');
        });

        // Existing answers: best available value is the question as it is today.
        DB::table('evaluator_review_answers')->update([
            'question_text' => DB::raw('(SELECT text FROM evaluation_questions WHERE evaluation_questions.id = evaluator_review_answers.question_id)'),
            'max_marks' => DB::raw('(SELECT max_marks FROM evaluation_questions WHERE evaluation_questions.id = evaluator_review_answers.question_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('evaluator_review_answers', function (Blueprint $table) {
            $table->dropColumn(['question_text', 'max_marks']);
        });
    }
};
