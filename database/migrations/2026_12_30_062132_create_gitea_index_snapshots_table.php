<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gitea_index_snapshots', function (Blueprint $table) {
            $table->string('token_hash', 64)->primary();
            $table->json('repositories');
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gitea_index_snapshots');
    }
};
