import { useState } from 'react'
import { Head, Link, router } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'

const STATE_COLORS = {
    draft:     'badge-gray',
    generated: 'badge-blue',
    locked:    'badge-orange',
    published: 'badge-green',
    revoked:   'badge-red',
}

export default function ReportCardsIndex({ session, cards, stats }) {
    const [publishTarget, setPublishTarget] = useState(null)

    const bulkAction = (action) => {
        router.post(`/admin/report-cards/${action}`, { session_id: session.id })
    }

    const confirmPublish = () => {
        if (publishTarget === 'bulk') {
            router.post('/admin/report-cards/bulk-publish', { session_id: session.id }, {
                onFinish: () => setPublishTarget(null),
            })
            return
        }

        if (publishTarget) {
            router.post(`/admin/report-cards/${publishTarget}/publish`, {}, {
                onFinish: () => setPublishTarget(null),
            })
        }
    }

    const selectedCard = cards.find(card => card.id === publishTarget)

    return (
        <>
            <Head title="Report Cards" />
            <AdminLayout title="Report Cards">
                <div className="space-y-5">
                    {publishTarget && (
                        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4"
                            role="presentation">
                            <section className="card w-full max-w-lg p-6 shadow-xl" role="alertdialog"
                                aria-modal="true" aria-labelledby="publish-confirm-title"
                                aria-describedby="publish-confirm-description">
                                <h3 id="publish-confirm-title" className="text-lg font-semibold text-slate-900">
                                    Confirm report publication
                                </h3>
                                <p id="publish-confirm-description" className="mt-2 text-sm text-slate-600">
                                    {publishTarget === 'bulk'
                                        ? `You are about to publish ${stats.locked} locked report card(s) for ${session.name}. Students will be able to access published reports.`
                                        : `You are about to publish the report card for ${selectedCard?.student?.full_name ?? 'this student'}. Students will be able to access the published report.`}
                                </p>
                                <p className="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
                                    Publication is a formal release. Check the report card previews and resolve any outstanding corrections before continuing.
                                </p>
                                <div className="mt-5 flex justify-end gap-2">
                                    <button type="button" onClick={() => setPublishTarget(null)} className="btn-secondary text-sm">
                                        Cancel
                                    </button>
                                    <button type="button" onClick={confirmPublish} className="btn-primary text-sm">
                                        Confirm publication
                                    </button>
                                </div>
                            </section>
                        </div>
                    )}
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{session.name}</h2>
                            <p className="page-subtitle">{session.class?.name} · {cards.length} students</p>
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
                            <button onClick={() => setPublishTarget('bulk')} className="btn-primary text-sm"
                                disabled={stats.locked === 0}>
                                Publish All Locked
                            </button>
                        </div>
                    </div>

                    {/* Stats */}
                    <div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
                        {[
                            { label: 'Total',     value: stats.total,     color: 'text-slate-800' },
                            { label: 'Generated', value: stats.generated, color: 'text-blue-700' },
                            { label: 'Locked',    value: stats.locked,    color: 'text-amber-600' },
                            { label: 'Published', value: stats.published, color: 'text-green-700' },
                            { label: 'Integrity issues', value: stats.integrity_failed ?? 0, color: 'text-red-700' },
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
                                        <th>Student</th>
                                        <th>Mean Grade</th>
                                        <th>State</th>
                                        <th>Integrity</th>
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
                                            <td>
                                                {card.integrity_valid
                                                    ? <span className="text-xs font-medium text-green-700">Verified</span>
                                                    : <span className="text-xs font-semibold text-red-700" title="Regenerate this card before locking or publishing">Review required</span>}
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
                                                            disabled={!card.integrity_valid}
                                                            title={!card.integrity_valid ? 'Regenerate this report card before locking it.' : undefined}
                                                            className="btn-ghost px-2 py-1 text-xs text-amber-700">
                                                            Lock
                                                        </button>
                                                    )}
                                                    {card.state === 'locked' && (
                                                        <button onClick={() => setPublishTarget(card.id)}
                                                            disabled={!card.integrity_valid}
                                                            title={!card.integrity_valid ? 'This report card failed its integrity check.' : undefined}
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
