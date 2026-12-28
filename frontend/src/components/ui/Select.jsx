import { forwardRef, useId } from 'react'
import { cn } from '../../utils/cn'

/**
 * Ô chọn có nhãn, gợi ý và lỗi — cùng kiểu với Input, dùng trực tiếp với react-hook-form.
 * Dùng <select> gốc: điện thoại mở bảng chọn của hệ điều hành, gõ chữ cái là nhảy tới mục.
 */
const Select = forwardRef(function Select({ label, hint, error, className, id: idProp, children, ...props }, ref) {
  const autoId = useId()
  const id = idProp ?? autoId
  const hintId = hint ? `${id}-hint` : undefined
  const errorId = error ? `${id}-error` : undefined

  return (
    <div className={cn('space-y-1.5', className)}>
      {label && (
        <label htmlFor={id} className="block text-sm font-medium text-fg">
          {label}
        </label>
      )}
      <select
        id={id}
        ref={ref}
        aria-invalid={Boolean(error) || undefined}
        aria-describedby={[errorId, hint && !error ? hintId : null].filter(Boolean).join(' ') || undefined}
        className={cn(
          'h-11 w-full cursor-pointer rounded-control border bg-surface px-3 text-base text-fg disabled:cursor-wait disabled:opacity-60',
          'transition-colors focus:outline-none focus:ring-2',
          error ? 'border-danger focus:ring-danger/40' : 'border-control focus:border-primary focus:ring-primary/30',
        )}
        {...props}
      >
        {children}
      </select>
      {hint && !error && (
        <p id={hintId} className="text-sm text-muted">
          {hint}
        </p>
      )}
      {error && (
        <p id={errorId} role="alert" className="text-sm text-danger">
          {error}
        </p>
      )}
    </div>
  )
})

export default Select
