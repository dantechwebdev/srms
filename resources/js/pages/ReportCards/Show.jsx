import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'

const STATE_COLORS = {
    draft:     'badge-gray',
    generated: 'badge-blue',
    locked:    'badge-orange',
    published: 'badge-green',
    revoked:   'badge-red',
}

const ACTION_LABELS = {
    'state_transition:draft->generated':     'Generated',
    'state_transition:generated->locked':    'Locked',
    'state_transition:locked->generated':    'Unlocked',
    'state_transition:locked->published':    'Published',
    'state_transition:published->revoked':   'Revoked',
    'pin_view':                              'Viewed via PIN',
}

function InfoRow({ label, value }) {
    return (
        <div className="flex flex-col sm:flex-row sm:gap-4">
            <dt className="text-xs font-medium text-slate-500 uppercase tracking-wide w-32 shrink-0 pt-0.5">
                {label}
            </dt>
            <dd className="text-sm text-slate-800">{value ?? '—'}</dd>
        </div>
    )
}

export default function ReportCardsShow({ card, trail, valid }) {
    const [showRevoke, setShowRevoke] = useState(false)
    const [showPublish, setShowPublish] = useState(false)
    const [showRegenerate, setShowRegenerate] = useState(false)
    const { data, setData, post, processing } = useForm({ reason: '' })

    const sessionId = card.exam_session?.id

    return (
        <>
            <Head title={`Report Card — ${card.student?.full_name}`} />
            <AdminLayout title="Report Card">
                <div className="max-w-3xl space-y-5">
                    {/* Header */}
                    <div className="card p-6">
                        <div className="flex items-start justify-between gap-4 flex-wrap">
                            <div>
                                <div className="flex items-center gap-3 mb-1">
                                    <h2 className="text-lg font-semibold text-slate-900">
                                        {card.student?.full_name}
                                    </h2>
                                    <span className={STATE_COLORS[card.state] ?? 'badge-gray'}>
                                        {card.state}
                                    </span>
                                    {!valid && (
                                        <span className="badge-red text-xs">⚠ Integrity check failed</span>
                                    )}
                                </div>
                                <p className="text-sm text-slate-500 font-mono">
                                    {card.student?.admission_number}
                                </p>
                                <p className="text-sm text-slate-500 mt-0.5">
                                    {card.exam_session?.name} · v{card.version}
                                </p>
                            </div>

                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`/admin/report-cards/${card.id}/preview`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="btn-secondary text-sm"
                                >
                                    Preview
                                </a>

                                {card.state === 'generated' && (
                                    <>
                                        <button
                                            onClick={() => setShowRegenerate(true)}
                                            className="btn-secondary text-sm"
                                        >
                                            Re-generate
                                        </button>
                                        <button
                                            onClick={() => router.post(`/admin/report-cards/${card.id}/lock`)}
                                            className="btn-secondary text-sm text-amber-700"
                                            disabled={!valid}
                                            title={!valid ? 'Regenerate this report card before locking it.' : undefined}
                                        >
                                            Lock
                                        </button>
                                    </>
                                )}

                                {card.state === 'locked' && (
                                    <>
                                        <button
                                            onClick={() => router.post(`/admin/report-cards/${card.id}/unlock`)}
                                            className="btn-secondary text-sm"
                                        >
                                            Unlock
                                        </button>
                                        <button
                                            onClick={() => setShowPublish(true)}
                                            className="btn-primary text-sm"
                                            disabled={!valid}
                                            title={!valid ? 'This report card failed its integrity check.' : undefined}
                                        >
                                            Publish
                                        </button>
                                    </>
                                )}

                                {card.state === 'published' && (
                                    <button
                                        onClick={() => setShowRevoke(true)}
                                        className="btn-danger text-sm"
                                    >
                                        Revoke
                                    </button>
                                )}
                            </div>
                        </div>
                    </div>

                    {!valid && (
                        <div className="rounded-lg border border-red-200 bg-red-50 p-4" role="alert">
                            <p className="font-semibold text-red-800">This report card failed its integrity check.</p>
                            <p className="mt-1 text-sm text-red-700">
                                Do not lock or publish this snapshot. If it is generated, regenerate it from the source results. If it is locked, unlock it first, then regenerate and review it again.
                            </p>
                        </div>
                    )}

                    {/* Results snapshot */}
                    {card.snapshot?.results && (
                        <div className="card overflow-hidden">
                            <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                                <span className="font-semibold text-slate-800">Results Snapshot</span>
                                <div className="flex gap-4 text-sm">
                                    <span className="text-blue-700 font-bold">
                                        {card.snapshot.results.mean_grade}
                                    </span>
                                    <span className="text-slate-500">
                                        {card.snapshot.results.total_points} pts
                                    </span>
                                    <span className="text-slate-500">
                                        {card.snapshot.results.avg_score}% avg
                                    </span>
                                </div>
                            </div>
                            <table className="table text-sm">
                                <thead>
                                    <tr>
                                        <th>Subject</th>
                                        <th className="text-center">Score</th>
                                        <th className="text-center">Grade</th>
                                        <th>Remark</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {card.snapshot.results.subjects?.map((row, i) => (
                                        <tr key={i}>
                                            <td className="font-medium text-slate-800">
                                                {row.subject_name}
                                            </td>
                                            <td className="text-center font-mono">
                                                {row.is_absent
                                                    ? <span className="text-slate-400 italic">ABS</span>
                                                    : row.raw_score ?? '—'
                                                }
                                            </td>
                                            <td className="text-center font-bold text-blue-700">
                                                {row.grade ?? '—'}
                                            </td>
                                            <td className="text-slate-500 text-xs">{row.remark ?? '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {/* Metadata */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Card Metadata</h3>
                        <dl className="space-y-3">
                            <InfoRow label="Content hash" value={
                                <code className="text-xs font-mono text-slate-600 break-all">
                                    {card.content_hash}
                                </code>
                            } />
                            <InfoRow label="Integrity"
                                value={valid
                                    ? <span className="text-green-700 font-medium">✓ Verified</span>
                                    : <span className="text-red-600 font-medium">✗ Failed</span>
                                }
                            />
                            <InfoRow label="Generated by"  value={card.generated_by?.name} />
                            <InfoRow label="Generated at"  value={card.generated_at ? new Date(card.generated_at).toLocaleString() : null} />
                            <InfoRow label="Locked by"     value={card.locked_by?.name} />
                            <InfoRow label="Published by"  value={card.published_by?.name} />
                            <InfoRow label="Published at"  value={card.published_at ? new Date(card.published_at).toLocaleString() : null} />
                        </dl>
                    </div>

                    {/* Audit trail */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Audit Trail</h3>
                        {trail.length === 0 ? (
                            <p className="text-sm text-slate-500">No events recorded yet.</p>
                        ) : (
                            <div className="space-y-2">
                                {trail.map((log, i) => (
                                    <div key={i} className="flex items-start gap-3 text-sm">
                                        <div className="w-2 h-2 rounded-full bg-blue-400 mt-1.5 shrink-0" />
                                        <div className="flex-1">
                                            <span className="font-medium text-slate-800">
                                                {ACTION_LABELS[log.action] ?? log.action}
                                            </span>
                                            {log.actor && (
                                                <span className="text-slate-500 ml-2">by {log.actor.name}</span>
                                            )}
                                            <p className="text-xs text-slate-400 mt-0.5">
                                                {new Date(log.created_at).toLocaleString()}
                                                {log.ip_address && ` · ${log.ip_address}`}
                                            </p>
                                            {log.metadata?.reason && (
                                                <p className="text-xs text-red-600 mt-0.5">
                                                    Reason: {log.metadata.reason}
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Back link */}
                    {sessionId && (
                        <div className="pb-6">
                            <Link
                                href={`/admin/report-cards?session_id=${sessionId}`}
                                className="btn-secondary"
                            >
                                ← Back to Session Cards
                            </Link>
                        </div>
                    )}
                </div>

                {/* Regeneration confirmation */}
                {showRegenerate && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                        <section className="card w-full max-w-md p-6 shadow-lg" role="alertdialog"
                            aria-modal="true" aria-labelledby="regenerate-title">
                            <h3 id="regenerate-title" className="font-semibold text-slate-900 mb-2">Regenerate report card?</h3>
                            <p className="text-sm text-slate-600 mb-4">
                                A new snapshot version will be built from the current student, result, attendance, and teacher-comment records. The existing generated version will be superseded in the report-card history.
                            </p>
                            <div className="flex gap-3 justify-end">
                                <button type="button" onClick={() => setShowRegenerate(false)} className="btn-secondary">Cancel</button>
                                <button type="button" onClick={() => router.post(`/admin/report-cards/${card.id}/generate`, {}, {
                                    onFinish: () => setShowRegenerate(false),
                                })} className="btn-primary">Create new version</button>
                            </div>
                        </section>
                    </div>
                )}

                {/* Publication confirmation */}
                {showPublish && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                        <section className="card w-full max-w-md p-6 shadow-lg" role="alertdialog"
                            aria-modal="true" aria-labelledby="publish-title">
                            <h3 id="publish-title" className="font-semibold text-slate-900 mb-2">Publish report card?</h3>
                            <p className="text-sm text-slate-600 mb-4">
                                This releases the report card for <strong>{card.student?.full_name}</strong> to student access. Confirm that the results and comments have been reviewed.
                            </p>
                            <div className="flex gap-3 justify-end">
                                <button type="button" onClick={() => setShowPublish(false)} className="btn-secondary">Cancel</button>
                                <button type="button" onClick={() => router.post(`/admin/report-cards/${card.id}/publish`, {}, {
                                    onFinish: () => setShowPublish(false),
                                })} className="btn-primary">Confirm publication</button>
                            </div>
                        </section>
                    </div>
                )}

                {/* Revoke modal */}
                {showRevoke && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
                        <div className="card w-full max-w-md p-6 shadow-lg">
                            <h3 className="font-semibold text-slate-900 mb-2">Revoke report card</h3>
                            <p className="text-sm text-slate-600 mb-4">
                                This will permanently revoke the report card for{' '}
                                <strong>{card.student?.full_name}</strong>. The student will
                                no longer be able to access it. This cannot be undone.
                            </p>
                            <div className="mb-4">
                                <label className="label">Reason (optional)</label>
                                <textarea
                                    className="input resize-none"
                                    rows={2}
                                    value={data.reason}
                                    onChange={e => setData('reason', e.target.value)}
                                    placeholder="e.g. Results were updated…"
                                />
                            </div>
                            <div className="flex gap-3 justify-end">
                                <button
                                    onClick={() => setShowRevoke(false)}
                                    className="btn-secondary"
                                >
                                    Cancel
                                </button>
                                <button
                                    disabled={processing}
                                    onClick={() => post(`/admin/report-cards/${card.id}/revoke`, {
                                        onSuccess: () => setShowRevoke(false),
                                    })}
                                    className="btn-danger"
                                >
                                    {processing ? 'Revoking…' : 'Revoke'}
                                </button>
                            </div>
                        </div>
                    </div>
                )}
            </AdminLayout>
        </>
    )
}
