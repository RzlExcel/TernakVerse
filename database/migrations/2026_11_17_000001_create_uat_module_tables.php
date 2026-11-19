<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('uat_submissions', function (Blueprint $table): void {
            $table->id();
            $table->string('respondent_name', 255);
            $table->string('organization', 255);
            $table->string('tester_role', 100);
            $table->string('browser', 100);
            $table->string('go_live_recommendation', 50);
            $table->text('technical_findings')->nullable();
            $table->text('development_feedback')->nullable();
            $table->decimal('sus_score', 5, 2)->nullable();
            $table->string('sus_grade', 30)->nullable();
            $table->integer('passed_count')->default(0);
            $table->integer('passed_with_notes_count')->default(0);
            $table->integer('failed_count')->default(0);
            $table->integer('blocked_count')->default(0);
            $table->string('status', 30)->default('submitted');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();
        });

        Schema::create('uat_submission_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('uat_submission_id')->constrained('uat_submissions')->cascadeOnDelete();
            $table->string('device_type', 100);
            $table->timestamps();
        });

        Schema::create('uat_test_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('uat_submission_id')->constrained('uat_submissions')->cascadeOnDelete();
            $table->string('test_case_code', 20);
            $table->string('result', 30);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('uat_sus_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('uat_submission_id')->constrained('uat_submissions')->cascadeOnDelete();
            $table->smallInteger('question_number');
            $table->smallInteger('answer');
            $table->decimal('contribution_score', 4, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('uat_sus_responses');
        Schema::dropIfExists('uat_test_results');
        Schema::dropIfExists('uat_submission_devices');
        Schema::dropIfExists('uat_submissions');
    }
};
