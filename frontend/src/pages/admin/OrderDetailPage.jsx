import { ArrowCounterClockwise, ArrowLeft, CheckCircle, Money, Package, Truck, Warehouse, WarningCircle, XCircle } from '@phosphor-icons/react'
import { Alert, App, Avatar, Button, Card, Col, Descriptions, Flex, Popconfirm, Result, Row, Skeleton, Table, Tag, Typography } from 'antd'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { getErrorMessage } from '../../api/client'
import DeliveryFailedModal from '../../components/admin/DeliveryFailedModal'
import { ORDER_STATUS_COLORS, paymentTag, useAdminOrder, useOrderActions } from '../../features/admin/orders'
import { RETURN_STATUS_COLORS } from '../../features/admin/returns'
import { formatDateTime, formatVND, formatWeight } from '../../utils/format'

/** Nút cho từng trạng thái kế tiếp (server gửi danh sách hợp lệ trong allowed_next). */
const STATUS_ACTIONS = {
  confirmed: {
    label: 'Xác nhận đơn',
    icon: CheckCircle,
    confirm: 'Xác nhận đơn này?',
  },
  shipping: {
    label: 'Bắt đầu giao',
    icon: Truck,
    confirm: 'Chuyển đơn sang “Đang giao”?',
  },
  completed: {
    label: 'Đã giao xong',
    icon: Package,
    confirm: 'Đánh dấu đơn đã giao thành công?',
  },
}

/** Từ "Giao thất bại" quay lại "Đang giao". */
const REDELIVER_ACTION = { label: 'Giao lại', icon: Truck, confirm: 'Đã hẹn được khách, giao lại đơn này?' }

/** Đơn giao thất bại: cho admin biết đã giao mấy lần, vì sao, và hai hướng xử lý. */
function DeliveryAlert({ order }) {
  const { attempts, max_attempts: max, fail_reason: reason, fail_note: note, failed_at: failedAt } = order.delivery
  if (!reason || !['delivery_failed', 'cancelled'].includes(order.status.value)) return null

  const failed = order.status.value === 'delivery_failed'
  const detail = [`Lần giao ${attempts}/${max}`, formatDateTime(failedAt), note].filter(Boolean).join(' · ')

  return (
    <Alert
      type="warning"
      showIcon
      title={`Giao không thành công: ${reason.label}`}
      description={
        <>
          {detail}
          {failed && (
            <div>
              {attempts < max
                ? 'Liên hệ khách để giao lại, hoặc bấm “Hàng đã về kho” khi shipper trả hàng (đơn huỷ, tồn kho cộng lại).'
                : 'Đã giao đủ số lần. Khi shipper trả hàng, bấm “Hàng đã về kho” để huỷ đơn và cộng lại tồn kho.'}
            </div>
          )}
        </>
      }
      style={{ marginBottom: 16 }}
    />
  )
}

/** Cảnh báo trước khi xác nhận đơn COD của khách từng bom hàng. */
function BoomWarning({ order }) {
  const count = order.customer?.failed_deliveries ?? 0
  if (!count || order.status.value !== 'pending' || order.payment_method.value !== 'cod') return null

  return (
    <Alert
      type="warning"
      showIcon
      title={`Khách này từng bom ${count} đơn COD`}
      description={`Nên gọi ${order.phone} xác nhận trước khi gửi hàng.`}
      style={{ marginBottom: 16 }}
    />
  )
}

function ItemsCard({ order }) {
  const columns = [
    {
      title: 'Sản phẩm',
      dataIndex: 'product_name',
      render: (name, item) => (
        <Flex align="center" gap={12}>
          <Avatar shape="square" size={48} src={item.thumbnail} alt="">
            {name.charAt(0)}
          </Avatar>
          <Flex vertical gap={0} style={{ minWidth: 0 }}>
            {item.product_slug ? (
              <Typography.Link href={`/products/${item.product_slug}`} target="_blank" ellipsis>
                {name}
              </Typography.Link>
            ) : (
              <Typography.Text ellipsis>{name}</Typography.Text>
            )}
            {!item.product_slug && (
              <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                Sản phẩm đã ngừng bán
              </Typography.Text>
            )}
          </Flex>
        </Flex>
      ),
    },
    { title: 'Đơn giá', dataIndex: 'price', align: 'right', render: formatVND },
    { title: 'SL', dataIndex: 'quantity', align: 'right' },
    {
      title: 'Thành tiền',
      dataIndex: 'line_total',
      align: 'right',
      render: (value) => <Typography.Text strong>{formatVND(value)}</Typography.Text>,
    },
  ]

  return (
    <Card title={`Sản phẩm (${order.item_count})`} styles={{ body: { padding: 0 } }}>
      <Table rowKey="id" columns={columns} dataSource={order.items} pagination={false} scroll={{ x: 'max-content' }} />
      <Flex vertical gap={6} style={{ padding: 16, maxWidth: 320, marginInlineStart: 'auto' }}>
        <Flex justify="space-between">
          <Typography.Text type="secondary">Tạm tính</Typography.Text>
          <span>{formatVND(order.subtotal)}</span>
        </Flex>
        <Flex justify="space-between">
          <Typography.Text type="secondary">
            Phí vận chuyển{order.shipping_weight ? ` (${formatWeight(order.shipping_weight)})` : ''}
          </Typography.Text>
          <span>{formatVND(order.shipping_fee + order.shipping_discount)}</span>
        </Flex>
        {order.shipping_discount > 0 && (
          <Flex justify="space-between">
            <Typography.Text type="secondary">Freeship (shop chịu)</Typography.Text>
            <span>−{formatVND(order.shipping_discount)}</span>
          </Flex>
        )}
        <Flex justify="space-between" align="baseline">
          <Typography.Text strong>Tổng cộng</Typography.Text>
          <Typography.Text strong style={{ fontSize: 18 }}>
            {formatVND(order.total)}
          </Typography.Text>
        </Flex>
      </Flex>
    </Card>
  )
}

function PaymentCard({ order, onMarkPaid, onMarkRefunded, loading }) {
  const isTransfer = order.payment_method.value === 'bank_qr'
  const paid = order.payment_status.value === 'paid'
  const tag = paymentTag(order)

  return (
    <Card title="Thanh toán">
      <Descriptions
        column={1}
        size="small"
        items={[
          { label: 'Hình thức', children: order.payment_method.label },
          {
            label: 'Tình trạng',
            children: <Tag color={tag.color}>{tag.label}</Tag>,
          },
          {
            label: 'Số tiền',
            children: <Typography.Text strong>{formatVND(order.total)}</Typography.Text>,
          },
          ...(isTransfer
            ? [
                {
                  label: 'Nội dung CK',
                  children: (
                    <Typography.Text code copyable={{ text: order.code }}>
                      {order.code}
                    </Typography.Text>
                  ),
                },
              ]
            : []),
        ]}
      />

      {order.can_mark_paid && (
        <>
          <Alert
            type="warning"
            showIcon
            title="Chưa nhận được tiền"
            description={`Kiểm tra tài khoản ngân hàng có khoản ${formatVND(order.total)} với nội dung ${order.code} rồi bấm xác nhận.`}
            style={{ margin: '12px 0' }}
          />
          <Button type="primary" block icon={<Money size={16} />} loading={loading} onClick={onMarkPaid}>
            Đã nhận tiền
          </Button>
        </>
      )}
      {order.can_mark_refunded && (
        <>
          <Alert
            type="error"
            showIcon
            title="Đơn đã huỷ nhưng khách đã thanh toán"
            description={`Chuyển trả ${formatVND(order.total)} cho khách (liên hệ ${order.phone} để lấy số tài khoản) rồi bấm xác nhận.`}
            style={{ margin: '12px 0' }}
          />
          <Button danger type="primary" block icon={<ArrowCounterClockwise size={16} />} loading={loading} onClick={onMarkRefunded}>
            Đã hoàn tiền
          </Button>
        </>
      )}
      {!isTransfer && !paid && order.status.value !== 'cancelled' && (
        <Typography.Paragraph type="secondary" style={{ margin: '12px 0 0' }}>
          Đơn COD tự chuyển “Đã thanh toán” khi bấm “Đã giao xong”.
        </Typography.Paragraph>
      )}
    </Card>
  )
}

function RecipientCard({ order }) {
  return (
    <Card title="Giao hàng">
      <Descriptions
        column={1}
        size="small"
        items={[
          { label: 'Người nhận', children: order.recipient_name },
          {
            label: 'Điện thoại',
            children: <Typography.Link href={`tel:${order.phone}`}>{order.phone}</Typography.Link>,
          },
          { label: 'Địa chỉ', children: order.address },
          ...(order.note ? [{ label: 'Ghi chú', children: order.note }] : []),
          ...(order.customer
            ? [
                {
                  label: 'Tài khoản',
                  children: `${order.customer.name} · ${order.customer.email}`,
                },
                ...(order.customer.failed_deliveries
                  ? [
                      {
                        label: 'Bom hàng',
                        children: (
                          <Tag color={order.customer.cod_blocked ? 'red' : 'orange'}>
                            {order.customer.failed_deliveries} đơn{order.customer.cod_blocked && ' · đang khoá COD'}
                          </Tag>
                        ),
                      },
                    ]
                  : []),
              ]
            : []),
        ]}
      />
    </Card>
  )
}

/** Các yêu cầu trả hàng của đơn (mới nhất trước) → bấm sang trang xử lý. */
function ReturnsCard({ order }) {
  if (!order.returns?.length) return null

  return (
    <Card title="Yêu cầu trả hàng" styles={{ body: { padding: '8px 0' } }}>
      {order.returns.map((r) => (
        <Link key={r.id} to={`/admin/returns/${r.id}`} className="dashboard-row-link" style={{ color: 'inherit', padding: '8px 24px' }}>
          <Flex justify="space-between" align="center" gap={8}>
            <Flex vertical gap={0} style={{ minWidth: 0 }}>
              <Typography.Text strong>
                #{r.id} · {r.reason.label}
              </Typography.Text>
              <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                {r.items.reduce((sum, i) => sum + i.quantity, 0)} sản phẩm · {formatDateTime(r.created_at)}
                {r.refund_amount != null && ` · hoàn ${formatVND(r.refund_amount)}`}
              </Typography.Text>
            </Flex>
            <Tag color={RETURN_STATUS_COLORS[r.status.value]} style={{ marginInlineEnd: 0 }}>
              {r.status.label}
            </Tag>
          </Flex>
        </Link>
      ))}
    </Card>
  )
}

function OrderView({ order }) {
  const { message, modal } = App.useApp()
  const navigate = useNavigate()
  const { changeStatus, markPaid, markRefunded } = useOrderActions(order.id)
  const [failOpen, setFailOpen] = useState(false)
  const busy = changeStatus.isPending || markPaid.isPending || markRefunded.isPending

  const showError = (fallback) => (error) => message.error(getErrorMessage(error, fallback))

  // Không trả về promise của message (nó chỉ xong khi thông báo tắt) — nếu không hộp thoại sẽ treo vài giây.
  const notify = (text) => {
    message.success(text)
  }

  const runStatus = (status, extra) =>
    changeStatus
      .mutateAsync({ status, ...extra })
      .then((updated) => notify(`Đơn ${updated.code}: ${updated.status.label}`), showError('Không đổi được trạng thái'))

  const failed = order.status.value === 'delivery_failed'
  const onCancel = () =>
    modal.confirm({
      title: failed ? 'Hàng đã về tới kho?' : `Huỷ đơn ${order.code}?`,
      content: (
        <>
          {failed ? 'Đơn được huỷ và số lượng sản phẩm cộng lại vào kho.' : 'Số lượng sản phẩm trong đơn được hoàn lại kho.'} Không thể hoàn tác.
          {order.payment_status.value === 'paid' && (
            <Typography.Paragraph type="danger" strong style={{ margin: '8px 0 0' }}>
              Khách đã chuyển khoản {formatVND(order.total)} — nhớ hoàn tiền cho khách.
            </Typography.Paragraph>
          )}
        </>
      ),
      okText: failed ? 'Đã nhận hàng về' : 'Huỷ đơn',
      okButtonProps: { danger: true },
      cancelText: 'Không',
      onOk: () => runStatus('cancelled'),
    })

  const onMarkPaid = () =>
    modal.confirm({
      title: 'Xác nhận đã nhận tiền?',
      content: `Đã nhận ${formatVND(order.total)} với nội dung “${order.code}”. Khách sẽ thấy đơn “Đã thanh toán”.`,
      okText: 'Đã nhận tiền',
      cancelText: 'Chưa',
      onOk: () => markPaid.mutateAsync().then(() => notify('Đã xác nhận thanh toán'), showError('Không xác nhận được thanh toán')),
    })

  const onMarkRefunded = () =>
    modal.confirm({
      title: 'Xác nhận đã hoàn tiền?',
      content: `Bạn đã chuyển trả ${formatVND(order.total)} cho khách của đơn ${order.code}. Khách sẽ thấy “Đã hoàn tiền”.`,
      okText: 'Đã hoàn tiền',
      cancelText: 'Chưa',
      onOk: () => markRefunded.mutateAsync().then(() => notify('Đã ghi nhận hoàn tiền'), showError('Không ghi nhận được hoàn tiền')),
    })

  const forward = order.allowed_next.filter((next) => STATUS_ACTIONS[next.value])
  const canFail = order.allowed_next.some((next) => next.value === 'delivery_failed')
  const canCancel = order.allowed_next.some((next) => next.value === 'cancelled')

  return (
    <>
      <title>{`Đơn ${order.code} – Toy Store Admin`}</title>

      <Flex wrap justify="space-between" align="center" gap={12} style={{ marginBottom: 16 }}>
        <Flex align="center" gap={8} wrap>
          <Button type="text" icon={<ArrowLeft size={18} />} aria-label="Về danh sách đơn" onClick={() => navigate('/admin/orders')} />
          <Typography.Title level={4} style={{ margin: 0 }}>
            Đơn {order.code}
          </Typography.Title>
          <Tag color={ORDER_STATUS_COLORS[order.status.value]}>{order.status.label}</Tag>
          <Typography.Text type="secondary">Đặt lúc {formatDateTime(order.created_at)}</Typography.Text>
        </Flex>

        <Flex gap={8} wrap>
          {canCancel && (
            <Button danger icon={failed ? <Warehouse size={16} /> : <XCircle size={16} />} disabled={busy} onClick={onCancel}>
              {failed ? 'Hàng đã về kho' : 'Huỷ đơn'}
            </Button>
          )}
          {canFail && (
            <Button danger icon={<WarningCircle size={16} />} disabled={busy} onClick={() => setFailOpen(true)}>
              Giao thất bại
            </Button>
          )}
          {forward.map((next) => {
            const action = failed ? REDELIVER_ACTION : STATUS_ACTIONS[next.value]
            const Icon = action.icon
            // Đơn chuyển khoản chưa có tiền: vẫn cho xác nhận (admin tự quyết) nhưng nhắc trước.
            const warn = next.value === 'confirmed' && order.can_mark_paid
            return (
              <Popconfirm
                key={next.value}
                title={action.confirm}
                description={warn ? 'Đơn chuyển khoản này chưa nhận được tiền.' : undefined}
                okText="Đồng ý"
                cancelText="Không"
                onConfirm={() => runStatus(next.value)}
              >
                <Button
                  type="primary"
                  icon={<Icon size={16} />}
                  loading={changeStatus.isPending && changeStatus.variables?.status === next.value}
                  disabled={busy}
                >
                  {action.label}
                </Button>
              </Popconfirm>
            )
          })}
        </Flex>
      </Flex>

      <DeliveryFailedModal
        open={failOpen}
        loading={changeStatus.isPending}
        onCancel={() => setFailOpen(false)}
        onSubmit={(values) => runStatus('delivery_failed', values).then(() => setFailOpen(false))}
      />

      <BoomWarning order={order} />
      <DeliveryAlert order={order} />
      {order.status.value === 'cancelled' && (
        <Alert type="error" showIcon title="Đơn đã huỷ — tồn kho đã được hoàn lại." style={{ marginBottom: 16 }} />
      )}
      {order.status.value === 'completed' && <Alert type="success" showIcon title="Đơn đã hoàn thành." style={{ marginBottom: 16 }} />}

      <Row gutter={[16, 16]}>
        <Col xs={24} lg={16}>
          <ItemsCard order={order} />
        </Col>
        <Col xs={24} lg={8}>
          <Flex vertical gap={16}>
            <PaymentCard
              order={order}
              onMarkPaid={onMarkPaid}
              onMarkRefunded={onMarkRefunded}
              loading={markPaid.isPending || markRefunded.isPending}
            />
            <RecipientCard order={order} />
            <ReturnsCard order={order} />
          </Flex>
        </Col>
      </Row>
    </>
  )
}

export default function OrderDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { data: order, isPending, error, refetch } = useAdminOrder(id)

  if (isPending) return <Skeleton active paragraph={{ rows: 12 }} />

  if (error) {
    const notFound = error.response?.status === 404
    return (
      <Result
        status={notFound ? '404' : 'error'}
        title={notFound ? 'Không tìm thấy đơn hàng' : 'Không tải được đơn hàng'}
        extra={
          <Flex gap={8} justify="center">
            <Button onClick={() => navigate('/admin/orders')}>Về danh sách</Button>
            {!notFound && (
              <Button type="primary" onClick={() => refetch()}>
                Thử lại
              </Button>
            )}
          </Flex>
        }
      />
    )
  }

  return <OrderView order={order} />
}
