<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 16);
            $table->string('delivery_key');
            $table->text('subject');
            $table->text('body');
            $table->text('event_title')->nullable();
            $table->text('action_label');
            $table->text('action_url');
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'delivery_key']);
            $table->index('delivery_key');
            $table->index(['status', 'category', 'id']);
            $table->index(['status', 'claimed_at']);
        });

        Schema::create('email_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('category', 16);
            $table->timestamp('attempted_at')->index();
        });

        Schema::create('email_dispatch_lock', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
        });

        DB::table('email_dispatch_lock')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('email_dispatch_lock');
        Schema::dropIfExists('email_delivery_attempts');
        Schema::dropIfExists('email_deliveries');
    }
};
