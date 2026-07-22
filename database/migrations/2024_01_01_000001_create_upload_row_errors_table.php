<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('upload_row_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upload_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('row_number');
            $table->json('row_data')->nullable();
            $table->string('error_message');
            $table->timestamps();

            $table->index(['upload_id', 'row_number']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('upload_row_errors');
    }
};
