<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /* Opening Stock is not part of the simplified schema. This historical
         * migration remains in place for branch history but intentionally does
         * not create the legacy table. */
    }

    public function down(): void {}
};
