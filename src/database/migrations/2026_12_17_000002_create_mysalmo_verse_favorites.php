<?php

use App\Support\MySalmo\Storage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Storage::table('verse_favorites'), function (Blueprint $table) {
            $table->foreignId('account_id')->constrained(Storage::table('accounts'))->cascadeOnDelete();
            $table->char('language', 2);
            $table->unsignedSmallInteger('psalm');
            $table->unsignedSmallInteger('verse');
            $table->timestampTz('created_at');
            $table->primary(['account_id', 'language', 'psalm', 'verse']);
            $table->index(['account_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Storage::table('verse_favorites'));
    }
};
