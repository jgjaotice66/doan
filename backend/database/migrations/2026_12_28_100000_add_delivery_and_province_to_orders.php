<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tỉnh/thành nhận hàng (tính phí ship theo vùng), số lần giao và lần giao thất bại gần nhất;
 * mốc admin mở lại COD cho khách từng bom hàng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Mã trong config/provinces.php; đơn cũ để null (địa chỉ của chúng đã ghi sẵn tỉnh).
            $table->string('province', 30)->nullable()->after('address');
            $table->unsignedTinyInteger('delivery_attempts')->default(0)->after('completed_at');
            $table->string('delivery_fail_reason', 20)->nullable()->after('delivery_attempts');
            $table->string('delivery_fail_note')->nullable()->after('delivery_fail_reason');
            $table->timestamp('delivery_failed_at')->nullable()->after('delivery_fail_note');
        });

        DB::table('orders')->whereIn('status', ['shipping', 'completed'])->update(['delivery_attempts' => 1]);

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('cod_unlocked_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['province', 'delivery_attempts', 'delivery_fail_reason', 'delivery_fail_note', 'delivery_failed_at']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('cod_unlocked_at'));
    }
};
