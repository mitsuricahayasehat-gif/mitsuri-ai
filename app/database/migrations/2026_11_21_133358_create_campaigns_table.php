<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();

            $table->foreignId('brand_id')
                ->constrained('brands')
                ->restrictOnDelete();

            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->text('objective')->nullable();

            $table->string('campaign_type')->default('promotion');
            $table->text('promotion_details')->nullable();
            $table->text('terms_conditions')->nullable();
            $table->text('target_audience')->nullable();
            $table->text('call_to_action')->nullable();

            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();

            $table->jsonb('platforms')->nullable();
            $table->decimal('budget', 15, 2)->nullable();
            $table->string('currency', 3)->default('IDR');
            $table->string('status')->default('draft');

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['brand_id', 'slug']);
            $table->index(['brand_id', 'status']);
            $table->index(['start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
