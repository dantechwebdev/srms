// Input field with label and error
export function Field({ label, error, children, required }) {
    return (
        <div>
            {label && (
                <label className="label">
                    {label}
                    {required && <span className="text-red-500 ml-0.5">*</span>}
                </label>
            )}
            {children}
            {error && <p className="form-error">{error}</p>}
        </div>
    )
}

// Text input
export function Input({ error, className = '', ...props }) {
    return (
        <input
            className={`input ${error ? 'input-error' : ''} ${className}`}
            {...props}
        />
    )
}

// Select input
export function Select({ error, className = '', children, ...props }) {
    return (
        <select
            className={`input ${error ? 'input-error' : ''} ${className}`}
            {...props}
        >
            {children}
        </select>
    )
}

// Alert / flash message
export function Alert({ type = 'info', children, onDismiss }) {
    const styles = {
        success: 'bg-green-50 border-green-200 text-green-800',
        error:   'bg-red-50 border-red-200 text-red-800',
        warning: 'bg-amber-50 border-amber-200 text-amber-800',
        info:    'bg-blue-50 border-blue-200 text-blue-800',
    }

    return (
        <div role={type === 'error' ? 'alert' : 'status'} className={`flex items-start gap-3 px-4 py-3 rounded-[10px] border text-sm ${styles[type]}`}>
            <span className="flex-1">{children}</span>
            {onDismiss && (
                <button onClick={onDismiss} aria-label="Dismiss" className="flex h-8 w-8 items-center justify-center rounded-lg opacity-60 hover:opacity-100 text-lg leading-none">
                    ×
                </button>
            )}
        </div>
    )
}

// Status badge mapping student statuses to colors
export function StatusBadge({ status }) {
    const map = {
        active:      'badge-green',
        inactive:    'badge-gray',
        transferred: 'badge-blue',
        graduated:   'badge-purple',
        suspended:   'badge-orange',
        archived:    'badge-red',
    }
    return (
        <span className={map[status] ?? 'badge-gray'}>
            {status.charAt(0).toUpperCase() + status.slice(1)}
        </span>
    )
}

// Spinner
export function Spinner({ size = 'md' }) {
    const sizes = { sm: 'w-4 h-4', md: 'w-6 h-6', lg: 'w-8 h-8' }
    return (
        <svg className={`animate-spin text-blue-600 ${sizes[size]}`} fill="none" viewBox="0 0 24 24">
            <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
            <path className="opacity-75" fill="currentColor"
                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
        </svg>
    )
}

// Empty state
export function EmptyState({ title, description, action }) {
    return (
        <div className="flex flex-col items-center justify-center py-16 text-center">
            <div className="mb-4 flex h-12 w-12 items-center justify-center rounded-full" style={{ background: 'var(--brand-soft)' }}>
                <svg className="h-6 w-6 text-blue-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5}
                        d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                </svg>
            </div>
            <p className="mb-1 font-semibold text-slate-800">{title}</p>
            {description && <p className="mb-5 max-w-sm text-sm leading-relaxed text-slate-500">{description}</p>}
            {action}
        </div>
    )
}

// Pagination
export function Pagination({ meta, onPageChange }) {
    if (!meta || meta.last_page <= 1) return null

    return (
        <nav aria-label="Pagination" className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm text-slate-600" style={{ borderTop: '1px solid var(--line-soft)' }}>
            <span>
                Showing {meta.from}–{meta.to} of {meta.total} records
            </span>
            <div className="flex gap-1">
                {Array.from({ length: meta.last_page }, (_, i) => i + 1).map((page) => (
                    <button
                        key={page}
                        onClick={() => onPageChange(page)}
                        aria-current={page === meta.current_page ? 'page' : undefined}
                        aria-label={`Page ${page}`}
                        className={`h-9 min-w-9 rounded-lg px-2 text-xs font-medium transition-colors tnum
                            ${page === meta.current_page
                                ? 'bg-blue-700 text-white'
                                : 'hover:bg-slate-100 text-slate-600'
                            }`}
                    >
                        {page}
                    </button>
                ))}
            </div>
        </nav>
    )
}

// Confirm modal
export function ConfirmModal({ open, title, message, confirmLabel = 'Confirm', onConfirm, onCancel, dangerous }) {
    if (!open) return null
    return (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/50 p-4 sm:items-center" role="presentation" onClick={onCancel}>
            <div role="alertdialog" aria-modal="true" aria-label={title} onClick={(e) => e.stopPropagation()}
                className="panel w-full max-w-md p-6" style={{ boxShadow: 'var(--shadow-pop)' }}>
                <h3 className="text-base font-semibold text-slate-900 mb-2">{title}</h3>
                <p className="text-sm text-slate-600 mb-6">{message}</p>
                <div className="flex gap-3 justify-end">
                    <button onClick={onCancel} className="btn-secondary">Cancel</button>
                    <button
                        onClick={onConfirm}
                        className={dangerous ? 'btn-danger' : 'btn-primary'}
                    >
                        {confirmLabel}
                    </button>
                </div>
            </div>
        </div>
    )
}
