<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email OTP challenges of the Admin login (SPA + Bearer) and of the step-up confirmation. Only an
 * APP_KEY-keyed HMAC of the code is stored; `binding_hash` ties a challenge to ONE pending login
 * (or one Bearer challenge token, or one full session for step-up).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_login_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 16);
            $table->char('binding_hash', 64);
            $table->char('code_hash', 64);
            $table->unsignedInteger('epoch')->default(0);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('resend_count')->default(0);
            $table->dateTime('expires_at');
            $table->dateTime('last_sent_at')->nullable();
            $table->dateTime('consumed_at')->nullable();
            $table->timestamps();

            $table->unique(['purpose', 'binding_hash']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_login_challenges');
    }
};
