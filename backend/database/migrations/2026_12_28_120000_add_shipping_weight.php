<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cân nặng + kích thước hộp của sản phẩm (tính phí ship); cân nặng tính phí và số tiền freeship đã giảm của đơn.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Gram, đã gồm hộp. Kích thước hộp (cm) không bắt buộc: chỉ cần cho hàng to mà nhẹ.
            $table->unsignedInteger('weight')->default(500)->after('gender');
            $table->unsignedSmallInteger('length_cm')->nullable()->after('weight');
            $table->unsignedSmallInteger('width_cm')->nullable()->after('length_cm');
            $table->unsignedSmallInteger('height_cm')->nullable()->after('width_cm');
        });

        Schema::table('orders', function (Blueprint $table) {
            // shipping_fee = số khách trả (đã trừ freeship); phí gốc = shipping_fee + shipping_discount.
            $table->unsignedBigInteger('shipping_discount')->default(0)->after('shipping_fee');
            // Đơn cũ để null: hồi đó phí chưa tính theo cân nặng.
            $table->unsignedInteger('shipping_weight')->nullable()->after('shipping_discount');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['weight', 'length_cm', 'width_cm', 'height_cm']));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['shipping_discount', 'shipping_weight']));
    }
};
