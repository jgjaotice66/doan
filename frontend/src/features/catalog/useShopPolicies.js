import { ArrowsCounterClockwise, QrCode, Truck } from '@phosphor-icons/react'
import { formatVND } from '../../utils/format'
import { useShopInfo } from './queries'

/** "Phí ship từ 20.000 ₫… Đơn từ 2.000.000 ₫ giảm tới 50.000 ₫ phí ship" */
function shippingText({ same_province: fee, free_from: freeFrom, free_max: freeMax }) {
  const base = `Phí ship từ ${formatVND(fee)}, tính theo nơi nhận và cân nặng.`
  if (!freeFrom) return base
  return `${base} Đơn từ ${formatVND(freeFrom)} được ${freeMax ? `giảm tới ${formatVND(freeMax)} phí ship` : 'miễn phí ship'}.`
}

/**
 * Chính sách cửa hàng lấy từ backend (/shop) để luôn khớp cấu hình thật:
 * phí ship và freeship (Cài đặt cửa hàng), số ngày đổi trả (RETURN_DAYS), phương thức thanh toán.
 * Dùng ở trang chi tiết sản phẩm và footer.
 */
export function useShopPolicies() {
  const { data: shop } = useShopInfo()

  return [
    {
      icon: Truck,
      title: 'Giao hàng toàn quốc',
      text: shop ? shippingText(shop.shipping) : 'Đóng gói chống sốc',
    },
    {
      icon: ArrowsCounterClockwise,
      title: shop ? `Đổi trả trong ${shop.return_days} ngày` : 'Hỗ trợ đổi trả',
      text: 'Khi sản phẩm lỗi, giao sai hoặc thiếu phụ kiện',
    },
    {
      icon: QrCode,
      title: 'Thanh toán linh hoạt',
      text: 'Tiền mặt khi nhận hàng (COD) hoặc chuyển khoản QR',
    },
  ]
}
