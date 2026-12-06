<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Users are logins (staff, customers, team seat holders).
 * Imported members-script users only have an MD5 hash: it is kept in
 * legacy_password_md5 until the first successful login re-hashes it to bcrypt
 * (or the user sets a new password via a reset link), then it is wiped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->string('legacy_password_md5', 32)->nullable()->after('password');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['legacy_password_md5', 'last_login_at', 'disabled_at']);
        });
    }
};
