import { Head, Link, router } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'

export default function Session({ session, subjects, streams }) {
    const [subjectId, setSubjectId] = useState('')
    const [streamId, setStreamId]   = useState('')

    const openEntry = () => {
        if (!subjectId) return
        const params = new URLSearchParams({ subject_id: subjectId })
        if (streamId) params.append('stream_id', streamId)
        router.visit(`/admin/results/sessions/${session.id}/entry?${params}`)
    }

    return (
        <>
            <Head title={session.name} />
            <AdminLayout title="Exam Session">
                <div className="max-w-2xl space-y-5">
                    {/* Header */}
                    <div className="card p-6">
                        <div className="flex items-start justify-between flex-wrap gap-3">
                            <div>
                                <h2 className="text-lg font-semibold text-slate-900">{session.name}</h2>
                                <p className="text-sm text-slate-500 mt-0.5">
                                    {session.class?.name} · {session.term?.replace('_', ' ')} {session.year}
                                </p>
                            </div>
                            <span className={session.is_published ? 'badge-green' : 'badge-gray'}>
                                {session.is_published ? 'Published' : 'Draft'}
                            </span>
                        </div>

                        <div className="flex flex-wrap gap-3 mt-4 pt-4 border-t border-slate-100">
                            {session.is_published ? (
                                <button
                                    onClick={() => router.post(`/admin/results/sessions/${session.id}/unpublish`)}
                                    className="btn-secondary"
                                >
                                    Unpublish
                                </button>
                            ) : (
                                <button
                                    onClick={() => router.post(`/admin/results/sessions/${session.id}/publish`)}
                                    className="btn-primary"
                                >
                                    Publish Results
                                </button>
                            )}
                            <Link href={`/admin/results/sessions/${session.id}/report`} className="btn-secondary">
                                View Report
                            </Link>
                            <Link href={`/admin/pins`} className="btn-secondary">
                                Manage PINs
                            </Link>
                            <Link href="/admin/results" className="btn-ghost text-sm">
                                ← All Sessions
                            </Link>
                        </div>
                    </div>

                    {/* Entry sheet selector */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Enter Results by Subject</h3>

                        {session.is_published && (
                            <div className="mb-4 px-4 py-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
                                This session is published. Unpublish it to edit results.
                            </div>
                        )}

                        <div className="flex flex-wrap gap-3 items-end">
                            <div className="flex-1 min-w-36">
                                <label className="label">Subject</label>
                                <select className="input" value={subjectId}
                                    onChange={e => setSubjectId(e.target.value)}>
                                    <option value="">Select subject…</option>
                                    {subjects.map(s => (
                                        <option key={s.id} value={s.id}>{s.name} ({s.code})</option>
                                    ))}
                                </select>
                            </div>
                            {streams?.length > 0 && (
                                <div className="w-36">
                                    <label className="label">Stream (optional)</label>
                                    <select className="input" value={streamId}
                                        onChange={e => setStreamId(e.target.value)}>
                                        <option value="">All streams</option>
                                        {streams.map(s => (
                                            <option key={s.id} value={s.id}>{s.name}</option>
                                        ))}
                                    </select>
                                </div>
                            )}
                            <button
                                onClick={openEntry}
                                disabled={!subjectId || session.is_published}
                                className="btn-primary mb-0.5"
                            >
                                Open Entry Sheet
                            </button>
                        </div>
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
