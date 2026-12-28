import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState } from '../../components/ui'
import { formatNaira } from '../../hooks/useCurrency'
import { useLearnerTerms } from '../../hooks/useLabels'

const STATUS_CLS = {
    paid: 'badge-green', partially_paid: 'badge-blue', unpaid: 'badge-gray',
    overdue: 'badge-red', cancelled: 'badge-gray',
}

export default function StudentLedger({ student, invoices }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const totalBilled    = invoices.reduce((sum, i) => sum + Number(i.total_amount), 0)
    const totalOutstanding = invoices.reduce((sum, i) => sum + Number(i.balance), 0)

    return (
        <>
            <Head title={`Fee Ledger — ${student.full_name}`} />
            <AdminLayout title={`${learnerLabel} Fee Ledger`}>
                <div className="space-y-5 max-w-4xl">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{student.full_name}</h2>
                            <p className="page-subtitle font-mono">{student.admission_number}</p>
                        </div>
                    </div>

                    <div className="card p-5 grid grid-cols-2 gap-4 text-sm">
                        <div><p className="text-xs text-slate-400">Total billed (all terms)</p><p className="font-mono text-lg font-semibold">{formatNaira(totalBilled)}</p></div>
                        <div><p className="text-xs text-slate-400">Total outstanding</p><p className="font-mono text-lg font-semibold text-red-600">{formatNaira(totalOutstanding)}</p></div>
                    </div>

                    <div className="card overflow-hidden">
                        {invoices.length === 0 ? (
                            <EmptyState title="No invoices" description={`This ${learnerTerm} has no fee invoices yet.`} />
                        ) : (
                            <table className="table">
                                <thead><tr><th>Invoice #</th><th>Term</th><th className="text-right">Total</th><th className="text-right">Paid</th><th className="text-right">Balance</th><th>Status</th></tr></thead>
                                <tbody>
                                    {invoices.map(inv => (
                                        <tr key={inv.id}>
                                            <td className="font-mono text-xs">
                                                <Link href={`/admin/fees/invoices/${inv.id}`} className="text-blue-700 hover:underline">{inv.invoice_number}</Link>
                                            </td>
                                            <td className="text-sm text-slate-500">{inv.term?.academic_session?.name} — {inv.term?.name}</td>
                                            <td className="text-right font-mono">{formatNaira(inv.total_amount)}</td>
                                            <td className="text-right font-mono text-green-700">{formatNaira(inv.amount_paid)}</td>
                                            <td className="text-right font-mono">{formatNaira(inv.balance)}</td>
                                            <td><span className={`${STATUS_CLS[inv.status] ?? 'badge-gray'} text-xs capitalize`}>{inv.status.replace('_', ' ')}</span></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
