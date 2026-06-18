<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Token store for the password-reset broker (config/auth.php passwords.users.table).
// Laravel's default skeleton ships this in the users migration, but this project's
// custom users migration only creates `users`, so without this `forgot-password`
// and `reset-password` fail with "no such table: password_reset_tokens".
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
    }
};
