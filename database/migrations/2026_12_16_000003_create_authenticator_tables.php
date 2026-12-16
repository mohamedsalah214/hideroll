<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One key per user for all their 2FA codes, wrapped with the master key.
        Schema::create('authenticator_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('encrypted_key', 128);
            $table->string('key_nonce', 64);
            $table->timestamps();
        });

        // Each code (issuer, account, secret, digits…) is one encrypted JSON blob.
        Schema::create('authenticator_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('encrypted_data')->nullable();
            $table->string('nonce', 64)->nullable();
            $table->boolean('is_deleted')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authenticator_entries');
        Schema::dropIfExists('authenticator_keys');
    }
};
