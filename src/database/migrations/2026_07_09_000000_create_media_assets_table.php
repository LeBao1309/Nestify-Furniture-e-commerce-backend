<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->string('cloudinary_id')->unique(); // internal — never exposed
            $table->string('url');                      // Cloudinary secure_url
            $table->string('type')->default('image');   // MediaType: image|video
            $table->string('alt_text')->nullable();      // asset-level default description
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->string('original_filename')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('media_assets'); }
};
