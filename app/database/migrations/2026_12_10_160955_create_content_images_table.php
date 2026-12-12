<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create("content_images", function (Blueprint $table) {
            $table->id();

            $table->foreignId("content_version_id")
                ->constrained("content_versions")
                ->restrictOnDelete();

            $table->string("provider", 50);
            $table->string("model", 100);
            $table->text("prompt");

            $table->string("disk", 50)->default("public");
            $table->string("path");

            $table->unsignedSmallInteger("width")->nullable();
            $table->unsignedSmallInteger("height")->nullable();

            $table->string("mime_type", 100)->nullable();
            $table->unsignedBigInteger("file_size")->nullable();

            $table->string("status", 30)->default("pending");
            $table->boolean("is_selected")->default(false);

            $table->jsonb("metadata")->nullable();

            $table->timestamps();

            $table->index(["content_version_id", "status"]);
            $table->index(["content_version_id", "is_selected"]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists("content_images");
    }
};
