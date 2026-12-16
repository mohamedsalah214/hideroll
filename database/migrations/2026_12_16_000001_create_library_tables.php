<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An album. Its key is wrapped with the owner's master key, its name
        // with the album key, so the server knows neither.
        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 16)->default('album'); // uploads | album
            $table->string('encrypted_key', 128);
            $table->string('key_nonce', 64);
            $table->text('encrypted_name');
            $table->string('name_nonce', 64);

            // Public link: the album key travels in the URL fragment, never to the server.
            $table->string('share_token', 64)->nullable()->unique();
            $table->timestamp('share_expires_at')->nullable();
            $table->boolean('share_allows_download')->default(true);

            $table->timestamps();
            $table->softDeletes();
        });

        // A photo or video. Content, thumbnail and metadata are encrypted with
        // the file key; the file key is wrapped once per album it is in.
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('uploading'); // uploading | ready | deleted
            $table->string('object_path')->nullable();
            $table->unsignedBigInteger('size')->default(0);       // encrypted bytes
            $table->unsignedBigInteger('uploaded_bytes')->default(0);
            $table->string('header', 64);
            $table->string('thumb_path')->nullable();
            $table->unsignedInteger('thumb_size')->default(0);
            $table->string('thumb_header', 64)->nullable();
            $table->text('metadata');
            $table->string('metadata_header', 64);
            $table->boolean('is_favorite')->default(false);
            $table->timestamp('trashed_at')->nullable()->index();
            $table->timestamps();

            $table->index(['owner_id', 'updated_at']);
        });

        Schema::create('collection_item', function (Blueprint $table) {
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('encrypted_key', 128);
            $table->string('key_nonce', 64);
            $table->timestamps();

            $table->primary(['collection_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_item');
        Schema::dropIfExists('items');
        Schema::dropIfExists('collections');
    }
};
