import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { cartApi } from '../../api/cart'
import { useAuthStore } from '../../stores/authStore'

/**
 * Key gắn theo user: đăng xuất rồi đăng nhập tài khoản khác thì không thấy giỏ của người trước.
 */
export const cartKeys = {
  all: ['cart'],
  mine: (userId) => ['cart', userId ?? 'guest'],
}

const useCartKey = () => cartKeys.mine(useAuthStore((s) => s.user?.id))

/**
 * Giỏ của người đang đăng nhập; khách vãng lai thì không gọi API.
 */
export function useCart() {
  const token = useAuthStore((s) => s.token)
  return useQuery({
    queryKey: useCartKey(),
    queryFn: cartApi.get,
    enabled: Boolean(token),
  })
}

/**
 * Phí ship tới từng tỉnh/thành cho đúng giỏ này; giỏ đổi thì key đổi → tính lại.
 * Khoá con của ['shipping'] nên admin lưu bảng phí là làm mới luôn.
 */
export function useCartShipping(cart) {
  const userId = useAuthStore((s) => s.user?.id)
  const lines = cart.items.map((item) => `${item.id}:${item.quantity}:${item.line_total}`).join()
  return useQuery({ queryKey: ['shipping', 'cart', userId, lines], queryFn: cartApi.shipping, staleTime: 0 })
}

/**
 * API trả về cả giỏ mới sau mỗi thao tác → ghi thẳng vào cache,
 * tổng tiền và badge đổi ngay mà không cần gọi lại GET /cart.
 */
function useCartMutation(mutationFn) {
  const queryClient = useQueryClient()
  const key = useCartKey()
  return useMutation({
    mutationFn,
    onSuccess: (cart) => queryClient.setQueryData(key, cart),
  })
}

export const useAddToCart = () => useCartMutation(cartApi.add)
export const useUpdateCartItem = () => useCartMutation(cartApi.update)
export const useRemoveCartItem = () => useCartMutation(cartApi.remove)
