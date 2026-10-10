import { Head } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState } from '../../components/ui'
import { formatNaira } from '../../hooks/useCurrency'

const STATUS_CLS = {
    paid: 'badge-green', partially_paid: 'badge-blue', unpaid: 'badge-gray',
    overdue: 'badge-red', cancelled: 'badge-gray',
}

export default function ParentStudentShow({ student, report_cards, attendance, invoices }) {
    return (
        <>
            <Head title={student.full_name} />
            <AdminLayout title={student.full_name}>
                <div className="space-y-6 max-w-4xl">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{student.full_name}</h2>
                            <p className="page-subtitle font-mono">{student.admission_number} · {student.class?.name}{student.stream ? ` — ${student.stream.name}` : ''}</p>
                        </div>
                    </div>

                    {attendance.total > 0 && (
                        <div className="card p-5 flex items-center gap-6">
                            <div>
                                <p className="text-xs text-slate-400">Attendance (last 90 days)</p>
                                <p className="text-2xl font-semibold text-slate-800">{attendance.percentage}%</p>
                            </div>
                            <p className="text-sm text-slate-500">{attendance.present} of {attendance.total} school days present</p>
                        </div>
                    )}

                    <div className="card overflow-hidden">
                        <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm text-slate-800">Report Cards</div>
                        {report_cards.length === 0 ? (
                            <EmptyState title="No published report cards yet" description="Report cards appear here once the school publishes them." />
                        ) : (
                            <div className="divide-y divide-slate-100">
                                {report_cards.map(card => (
                                    <div key={card.id} className="flex items-center justify-between px-5 py-3">
                                        <div>
                                            <p className="text-sm font-medium text-slate-800">{card.exam_session}</p>
                                            <p className="text-xs text-slate-400">
                                                Published {card.published_at ? new Date(card.published_at).toLocaleDateString('en-NG') : ''}
                                                {card.mean_grade && ` · Overall: ${card.mean_grade}`}
                                            </p>
                                        </div>
                                        <a href={card.download_url} className="btn-secondary text-sm" target="_blank" rel="noopener noreferrer">
                                            View / Download
                                        </a>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="card overflow-hidden">
                        <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm text-slate-800">Fees</div>
                        {invoices.length === 0 ? (
                            <p className="px-5 py-6 text-sm text-slate-500">No invoices yet.</p>
                        ) : (
                            <table className="table">
                                <thead><tr><th>Term</th><th className="text-right">Total</th><th className="text-right">Balance</th><th>Status</th></tr></thead>
                                <tbody>
                                    {invoices.map(inv => (
                                        <tr key={inv.id}>
                                            <td className="text-sm text-slate-500">{inv.term?.academic_session?.name} — {inv.term?.name}</td>
                                            <td className="text-right font-mono">{formatNaira(inv.total_amount)}</td>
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
