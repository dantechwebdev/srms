import { Head, router } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { useLearnerTerms } from '../../hooks/useLabels'

const STATUS_COLORS = {
    promoted:  'badge-green',
    repeated:  'badge-orange',
    graduated: 'badge-purple',
    withdrawn: 'badge-red',
}

export default function PromotionHistory({ promotions, classes, filters }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const [classId, setClassId] = useState(filters?.class_id ?? '')
    const [year, setYear]       = useState(filters?.year ?? '')

    const handleLoad = e => {
        e.preventDefault()
        router.get('/admin/promotions/history', { class_id: classId, year: year || undefined },
            { preserveState: false })
    }

    return (
        <>
            <Head title="Promotion History" />
            <AdminLayout title="Promotion History">
                <div className="space-y-5">
                    <div className="page-header">
                        <h2 className="page-title">Promotion History</h2>
                        <a href="/admin/promotions" className="btn-secondary text-sm">← Promotions</a>
                    </div>

                    <form onSubmit={handleLoad} className="card p-4 flex flex-wrap gap-3 items-end">
                        <div className="flex-1 min-w-36">
                            <label className="label">Class</label>
                            <select className="input" value={classId} onChange={e => setClassId(e.target.value)}>
                                <option value="">Select class…</option>
                                {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </div>
                        <div className="w-28">
                            <label className="label">Year</label>
                            <input type="number" className="input" min={2000} value={year}
                                onChange={e => setYear(e.target.value)} placeholder="All" />
                        </div>
                        <button type="submit" disabled={!classId} className="btn-primary mb-0.5">Load</button>
                    </form>

                    {promotions && (
                        <div className="card overflow-hidden">
                            {promotions.length === 0 ? (
                                <div className="px-6 py-10 text-center text-slate-500 text-sm">No records found.</div>
                            ) : (
                                <table className="table">
                                    <thead>
                                        <tr>
                                            <th>{learnerLabel}</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Year</th>
                                            <th>Status</th>
                                            <th>Approved by</th>
                                            <th>Date</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {promotions.map(p => (
                                            <tr key={p.id}>
                                                <td className="font-medium text-slate-800">
                                                    {p.student?.full_name}
                                                    <p className="text-xs text-slate-400 font-mono">{p.student?.admission_number}</p>
                                                </td>
                                                <td>{p.from_class?.name ?? '—'}</td>
                                                <td>{p.to_class?.name ?? <span className="text-purple-700 italic">Graduated</span>}</td>
                                                <td className="text-slate-600">{p.from_year} → {p.to_year}</td>
                                                <td>
                                                    <span className={STATUS_COLORS[p.status] ?? 'badge-gray'}>
                                                        {p.status.charAt(0).toUpperCase() + p.status.slice(1)}
                                                    </span>
                                                </td>
                                                <td className="text-slate-600">{p.approved_by?.name ?? '—'}</td>
                                                <td className="text-slate-500 text-xs">
                                                    {p.promoted_at ? new Date(p.promoted_at).toLocaleDateString() : '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </div>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
