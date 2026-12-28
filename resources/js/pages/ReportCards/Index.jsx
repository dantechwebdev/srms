import { Head, Link, router } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { useLearnerTerms } from '../../hooks/useLabels'

const STATE_COLORS = {
    draft:     'badge-gray',
    generated: 'badge-blue',
    locked:    'badge-orange',
    published: 'badge-green',
    revoked:   'badge-red',
}

export default function ReportCardsIndex({ session, cards, stats }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const bulkAction = (action) => {
        router.post(`/admin/report-cards/${action}`, { session_id: session.id })
    }

    return (
        <>
            <Head title="Report Cards" />
            <AdminLayout title="Report Cards">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{session.name}</h2>
                            <p className="page-subtitle">{session.class?.name} · {cards.length} {learnerTerms}</p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <button onClick={() => router.post('/admin/report-cards/generate-bulk', { session_id: session.id })}
                                className="btn-secondary text-sm">
                                Generate All
                            </button>
                            <button onClick={() => bulkAction('bulk-lock')} className="btn-secondary text-sm"
                                disabled={stats.generated === 0}>
                                Lock All Generated
                            </button>
                            <button onClick={() => bulkAction('bulk-publish')} className="btn-primary text-sm"
                                disabled={stats.locked === 0}>
                                Publish All Locked
                            </button>
                        </div>
                    </div>

                    {/* Stats */}
                    <div className="grid grid-cols-4 gap-3">
                        {[
                            { label: 'Total',     value: stats.total,     color: 'text-slate-800' },
                            { label: 'Generated', value: stats.generated, color: 'text-blue-700' },
                            { label: 'Locked',    value: stats.locked,    color: 'text-amber-600' },
                            { label: 'Published', value: stats.published, color: 'text-green-700' },
                        ].map(s => (
                            <div key={s.label} className="card p-4 text-center">
                                <p className={`text-2xl font-bold ${s.color}`}>{s.value}</p>
                                <p className="text-xs text-slate-500">{s.label}</p>
                            </div>
                        ))}
                    </div>

                    {/* Cards table */}
                    <div className="card overflow-hidden">
                        {cards.length === 0 ? (
                            <div className="px-6 py-12 text-center text-slate-500 text-sm">
                                No report cards generated yet. Click "Generate All" to begin.
                            </div>
                        ) : (
                            <table className="table">
                                <thead>
                                    <tr>
                                        <th>{learnerLabel}</th>
                                        <th>Mean Grade</th>
                                        <th>State</th>
                                        <th>Version</th>
                                        <th>Generated</th>
                                        <th className="text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {cards.map(card => (
                                        <tr key={card.id}>
                                            <td>
                                                <p className="font-medium text-slate-800">
                                                    {card.student?.full_name}
                                                </p>
                                                <p className="text-xs text-slate-400 font-mono">
                                                    {card.student?.admission_number}
                                                </p>
                                            </td>
                                            <td className="font-bold text-blue-700">
                                                {card.snapshot?.results?.mean_grade ?? '—'}
                                            </td>
                                            <td>
                                                <span className={STATE_COLORS[card.state] ?? 'badge-gray'}>
                                                    {card.state}
                                                </span>
                                            </td>
                                            <td className="text-slate-500">v{card.version}</td>
                                            <td className="text-slate-500 text-xs">
                                                {card.generated_at
                                                    ? new Date(card.generated_at).toLocaleDateString()
                                                    : '—'}
                                            </td>
                                            <td className="text-right">
                                                <div className="flex gap-1 justify-end">
                                                    <Link href={`/admin/report-cards/${card.id}`}
                                                        className="btn-ghost px-2 py-1 text-xs">
                                                        View
                                                    </Link>
                                                    <a href={`/admin/report-cards/${card.id}/preview`}
                                                        target="_blank" rel="noreferrer"
                                                        className="btn-ghost px-2 py-1 text-xs">
                                                        Preview
                                                    </a>
                                                    {card.state === 'generated' && (
                                                        <button onClick={() => router.post(`/admin/report-cards/${card.id}/lock`)}
                                                            className="btn-ghost px-2 py-1 text-xs text-amber-700">
                                                            Lock
                                                        </button>
                                                    )}
                                                    {card.state === 'locked' && (
                                                        <button onClick={() => router.post(`/admin/report-cards/${card.id}/publish`)}
                                                            className="btn-ghost px-2 py-1 text-xs text-green-700">
                                                            Publish
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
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
