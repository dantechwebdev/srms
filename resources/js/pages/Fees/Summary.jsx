import { Head, router } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { formatNaira } from '../../hooks/useCurrency'

function StatCard({ label, value, tone = 'slate' }) {
    const tones = { slate: 'text-slate-800', green: 'text-green-700', red: 'text-red-600' }
    return (
        <div className="card p-5">
            <p className="text-xs text-slate-400">{label}</p>
            <p className={`font-mono text-2xl font-semibold mt-1 ${tones[tone]}`}>{value}</p>
        </div>
    )
}

export default function FeesSummary({ term, summary, terms }) {
    const changeTerm = (e) => router.get('/admin/fees/summary', { term_id: e.target.value }, { preserveState: true })

    return (
        <>
            <Head title="Financial Summary" />
            <AdminLayout title="Financial Summary">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Financial Summary</h2>
                            <p className="page-subtitle">{term ? `${term.academic_session?.name} — ${term.name}` : 'No term selected'}</p>
                        </div>
                        <select className="input w-64" value={term?.id ?? ''} onChange={changeTerm}>
                            {terms.map(t => <option key={t.id} value={t.id}>{t.academic_session?.name} — {t.name}</option>)}
                        </select>
                    </div>

                    {!summary ? (
                        <div className="card p-6 text-sm text-slate-600">Select a term above, or configure an academic session and term first.</div>
                    ) : (
                        <>
                            <div className="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
                                <StatCard label="Total billed" value={formatNaira(summary.total_billed)} />
                                <StatCard label="Total collected" value={formatNaira(summary.total_collected)} tone="green" />
                                <StatCard label="Total waived" value={formatNaira(summary.total_waived)} />
                                <StatCard label="Outstanding" value={formatNaira(summary.total_outstanding)} tone="red" />
                            </div>
                            <div className="grid sm:grid-cols-3 gap-4">
                                <StatCard label="Invoices issued" value={summary.invoice_count} />
                                <StatCard label="Fully paid" value={summary.paid_count} tone="green" />
                                <StatCard label="Overdue" value={summary.overdue_count} tone="red" />
                            </div>
                            <StatCard label="Approved expenses this term" value={formatNaira(summary.total_expenses)} />
                        </>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
