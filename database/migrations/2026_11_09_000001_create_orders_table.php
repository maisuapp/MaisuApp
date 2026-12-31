<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->bigIncrements('id');
            // Existing users.id is INT UNSIGNED, not BIGINT.
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');

            // service_providers.id uses BIGINT UNSIGNED.
            $table->unsignedBigInteger('service_provider_id')->nullable();
            $table->foreign('service_provider_id')->references('id')->on('service_providers')->onDelete('set null');

            $table->string('service_category', 120);
            $table->text('description');
            $table->string('status', 32)->default('pending');
            $table->decimal('price', 10, 2)->nullable();
            $table->string('guest_name', 120)->nullable();
            $table->string('guest_contact', 160)->nullable();
            $table->string('conversation_id', 80)->nullable()->index();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
