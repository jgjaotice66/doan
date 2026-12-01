import { api } from './client'

export const chatApi = {
  /**
   * Gửi 1 tin nhắn cho chatbot.
   * - context: "trí nhớ" bot trả về lần trước (bộ lọc, danh sách vừa hiện, câu đang hỏi dở) — gửi lại nguyên vẹn.
   * - product: slug sản phẩm khách đang mở (để bot hiểu "cái này còn hàng không?").
   * Trả { intent, text, products, orders, link, context, suggestions }.
   */
  send: ({ message, context, product }) =>
    api
      .post('/chat', { message, context: context ?? undefined, product: product ?? undefined })
      .then((res) => res.data.data),
}
