import { Form, Input, Modal, Select } from 'antd'
import { DELIVERY_FAIL_REASONS } from '../../features/admin/orders'

/**
 * Báo giao thất bại: bắt buộc chọn lý do (quyết định có tính là khách bom hàng hay không), ghi chú tuỳ chọn.
 * onSubmit({ reason, note }) trả về promise; xong thì đóng.
 */
export default function DeliveryFailedModal({ open, loading, onCancel, onSubmit }) {
  const [form] = Form.useForm()

  return (
    <Modal
      open={open}
      title="Giao hàng không thành công"
      okText="Ghi nhận"
      cancelText="Đóng"
      confirmLoading={loading}
      onCancel={onCancel}
      onOk={form.submit}
      destroyOnHidden
    >
      <Form form={form} layout="vertical" preserve={false} onFinish={onSubmit} disabled={loading}>
        <Form.Item
          name="reason"
          label="Lý do"
          extra="Từ chối nhận và không liên lạc được sẽ tính là bom hàng nếu cuối cùng hàng phải về kho."
          rules={[{ required: true, message: 'Vui lòng chọn lý do' }]}
        >
          <Select options={DELIVERY_FAIL_REASONS} placeholder="Chọn lý do shipper báo về" />
        </Form.Item>
        <Form.Item name="note" label="Ghi chú nội bộ" extra="Chỉ cửa hàng xem được." style={{ marginBottom: 0 }}>
          <Input.TextArea rows={3} maxLength={255} showCount placeholder="VD: gọi 3 cuộc không nghe máy" />
        </Form.Item>
      </Form>
    </Modal>
  )
}
