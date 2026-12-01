<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('gepg_inbox', function (Blueprint $table) {
            $table->string('kind', 32);
            $table->string('reference', 210);
            $table->char('digest', 64);
            $table->longText('payload');
            $table->primary(['kind', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gepg_inbox');
    }
};
