<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('malipopay_payments', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->string('type', 32);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 8)->default('TZS');
            $table->string('phone_number')->nullable()->index();
            $table->string('description')->nullable();
            $table->string('status', 32)->default('PENDING')->index();
            $table->text('link')->nullable();
            $table->json('request')->nullable();
            $table->json('response')->nullable();
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('malipopay_payments');
    }
};
