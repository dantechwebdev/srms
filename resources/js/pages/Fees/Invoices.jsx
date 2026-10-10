import { Head, Link, router, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState, Pagination, StatusBadge } from '../../components/ui'
import { useLabels } from '../../hooks/useLabels'
import { formatNaira } from '../../hooks/useCurrency'

const STATUS_CLS = {
    paid: 'badge-green', partially_paid: 'badge-blue', unpaid: 'badge-gray',
    overdue: 'badge-red', cancelled: 'badge-gray',
}

export default function FeeInvoices({ invoices, terms, classes, filters }) {
    const labels = useLabels()
    const { data, setData, post, processing } = useForm({ class_id: '', term_id: '' })

    const applyFilters = (overrides = {}) => {
        router.get('/admin/fees/invoices', { ...filters, ...overrides }, { preserveState: true, replace: true })
    }

    const issueForClass = (e) => {
        e.preventDefault()
        post('/admin/fees/invoices/issue-for-class')
    }

    return (
        <>
            <Head title="Invoices" />
            <AdminLayout title="Invoices">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Invoices</h2>
                            <p className="page-subtitle">{invoices.total} invoice{invoices.total !== 1 ? 's' : ''}</p>
                        </div>
                    </div>

                    <form onSubmit={issueForClass} className="card p-4 flex flex-wrap gap-3 items-end">
                        <div className="flex-1 min-w-40">
                            <label className="label" htmlFor="inv-class">Issue for whole {labels.class}</label>
                            <select id="inv-class" className="input" value={data.class_id} onChange={e => setData('class_id', e.target.value)}>
                                <option value="">Select {labels.class.toLowerCase()}…</option>
                                {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </div>
                        <div className="w-56">
                            <label className="label" htmlFor="inv-term">{labels.term}</label>
                            <select id="inv-term" className="input" value={data.term_id} onChange={e => setData('term_id', e.target.value)}>
                                <option value="">Select…</option>
                                {terms.map(t => <option key={t.id} value={t.id}>{t.academic_session?.name} — {t.name}</option>)}
                            </select>
                        </div>
                        <button type="submit" disabled={processing || !data.class_id || !data.term_id} className="btn-primary">
                            {processing ? 'Issuing…' : 'Issue invoices'}
                        </button>
                    </form>

                    <div className="card p-4 flex flex-wrap gap-3">
                        <select className="input w-56" value={filters?.term_id ?? ''} onChange={e => applyFilters({ term_id: e.target.value })}>
                            <option value="">All {labels.term.toLowerCase()}s</option>
                            {terms.map(t => <option key={t.id} value={t.id}>{t.academic_session?.name} — {t.name}</option>)}
                        </select>
                        <select className="input w-44" value={filters?.status ?? ''} onChange={e => applyFilters({ status: e.target.value })}>
                            <option value="">All statuses</option>
                            {['unpaid', 'partially_paid', 'paid', 'overdue', 'cancelled'].map(s => <option key={s} value={s}>{s.replace('_', ' ')}</option>)}
                        </select>
                    </div>

                    <div className="card overflow-hidden">
                        {invoices.data.length === 0 ? (
                            <EmptyState title="No invoices" description="Issue invoices for a class above to get started." />
                        ) : (
                            <>
                                <table className="table">
                                    <thead><tr><th>Invoice #</th><th>Student</th><th>{labels.term}</th><th className="text-right">Total</th><th className="text-right">Balance</th><th>Status</th></tr></thead>
                                    <tbody>
                                        {invoices.data.map(inv => (
                                            <tr key={inv.id}>
                                                <td className="font-mono text-xs">
                                                    <Link href={`/admin/fees/invoices/${inv.id}`} className="text-blue-700 hover:underline">{inv.invoice_number}</Link>
                                                </td>
                                                <td className="font-medium text-slate-800">{inv.student?.full_name}</td>
                                                <td className="text-sm text-slate-500">{inv.term?.name}</td>
                                                <td className="text-right font-mono">{formatNaira(inv.total_amount)}</td>
                                                <td className="text-right font-mono">{formatNaira(inv.balance)}</td>
                                                <td><span className={`${STATUS_CLS[inv.status] ?? 'badge-gray'} text-xs capitalize`}>{inv.status.replace('_', ' ')}</span></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                <Pagination meta={invoices} onPageChange={(page) => applyFilters({ page })} />
                            </>
                        )}
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
