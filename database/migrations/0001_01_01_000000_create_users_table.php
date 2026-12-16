<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();

            // The server never sees the password: the browser derives a login
            // key from it, and only a hash of that key is kept here.
            $table->string('login_key_hash');
            $table->string('recovery_auth_hash');

            // Key attributes: salts, KDF cost and wrapped keys. All ciphertext.
            $table->string('kek_salt', 64);
            $table->unsignedTinyInteger('ops_limit');
            $table->unsignedInteger('mem_limit');
            $table->string('encrypted_master_key', 128);
            $table->string('master_key_nonce', 64);
            $table->string('public_key', 64);
            $table->string('encrypted_secret_key', 128);
            $table->string('secret_key_nonce', 64);
            $table->string('master_key_with_recovery', 128);
            $table->string('master_key_with_recovery_nonce', 64);
            $table->string('recovery_key_with_master', 128);
            $table->string('recovery_key_with_master_nonce', 64);

            $table->boolean('is_admin')->default(false);
            $table->unsignedBigInteger('storage_limit')->nullable(); // bytes; null = no limit
            $table->timestamp('disabled_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
