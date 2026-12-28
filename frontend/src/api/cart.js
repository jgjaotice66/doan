import { api } from './client'

/**
 * Giỏ hàng. Mọi thao tác đều trả về toàn bộ giỏ mới:
 * { items, count, subtotal, has_unavailable, cod_allowed, shipping_weight (gram), free_shipping: { from, max, remaining } | null }
 */
const unwrap = (res) => res.data.data

export const cartApi = {
  get: () => api.get('/cart').then(unwrap),
  /** Phí ship của giỏ hiện tại tới từng tỉnh/thành: [{ code, name, zone, original, discount, fee }] */
  shipping: () => api.get('/cart/shipping').then(unwrap),
  add: ({ productId, quantity }) => api.post('/cart', { product_id: productId, quantity }).then(unwrap),
  update: ({ id, quantity }) => api.patch(`/cart/${id}`, { quantity }).then(unwrap),
  remove: (id) => api.delete(`/cart/${id}`).then(unwrap),
}
