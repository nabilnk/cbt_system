<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_periods', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_year_id')->nullable()->change();
            $table->unsignedBigInteger('semester_id')->nullable()->change();
            $table->string('calendar_mode', 16)->default('academic');
        });
        Schema::table('exam_periods', function (Blueprint $table) {
            $table->string('independent_code', 30)->nullable()
                ->virtualAs("CASE WHEN calendar_mode = 'independent' THEN code ELSE NULL END");
            $table->unique(['school_id', 'independent_code'], 'ep_independent_code_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('exam_periods')->where('calendar_mode', 'independent')->exists()) {
            throw new RuntimeException('Periode independen harus dipertahankan. Gunakan rollback aplikasi yang kompatibel.');
        }

        Schema::table('exam_periods', function (Blueprint $table) {
            $table->dropUnique('ep_independent_code_unique');
        });
        Schema::table('exam_periods', function (Blueprint $table) {
            $table->dropColumn(['independent_code', 'calendar_mode']);
        });
        Schema::table('exam_periods', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_year_id')->nullable(false)->change();
            $table->unsignedBigInteger('semester_id')->nullable(false)->change();
        });
    }
};
