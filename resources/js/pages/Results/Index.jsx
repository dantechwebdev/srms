import { Head, Link, router } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { ConfirmModal } from '../../components/ui'
import { useState } from 'react'

const EXAM_TYPE_LABELS = {
    opening: 'Opening', mid_term: 'Mid-Term', end_term: 'End of Term',
    mock_exam: 'Mock', continuous: 'CA',
}

export default function ResultsIndex({ sessions }) {
    const [deleteTarget, setDelete] = useState(null)

    return (
        <>
            <Head title="Results" />
            <AdminLayout title="Results">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Exam Sessions</h2>
                            <p className="page-subtitle">{sessions.length} session{sessions.length !== 1 ? 's' : ''}</p>
                        </div>
                        <Link href="/admin/results/sessions/create" className="btn-primary">
                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" /></svg>
                            New Session
                        </Link>
                    </div>

                    <div className="card overflow-hidden">
                        {sessions.length === 0 ? (
                            <div className="px-6 py-12 text-center text-slate-500 text-sm">
                                No exam sessions yet. Create one to start entering results.
                            </div>
                        ) : (
                            <table className="table">
                                <thead><tr>
                                    <th>Session</th><th>Class</th><th>Type</th>
                                    <th>Term / Year</th><th>Status</th><th className="text-right">Actions</th>
                                </tr></thead>
                                <tbody>
                                    {sessions.map(s => (
                                        <tr key={s.id}>
                                            <td>
                                                <Link href={`/admin/results/sessions/${s.id}`} className="font-medium text-slate-900 hover:text-blue-700">
                                                    {s.name}
                                                </Link>
                                            </td>
                                            <td>{s.class?.name ?? '—'}</td>
                                            <td className="text-slate-600">{EXAM_TYPE_LABELS[s.exam_type] ?? s.exam_type}</td>
                                            <td className="text-slate-600">{s.term?.replace('_', ' ')} {s.year}</td>
                                            <td>
                                                <span className={s.is_published ? 'badge-green' : 'badge-gray'}>
                                                    {s.is_published ? 'Published' : 'Draft'}
                                                </span>
                                            </td>
                                            <td className="text-right">
                                                <div className="flex gap-1 justify-end">
                                                    <Link href={`/admin/results/sessions/${s.id}`} className="btn-ghost px-2 py-1 text-xs">Open</Link>
                                                    <Link href={`/admin/results/sessions/${s.id}/report`} className="btn-ghost px-2 py-1 text-xs">Report</Link>
                                                    {!s.is_published && (
                                                        <button onClick={() => setDelete(s)} className="btn-ghost px-2 py-1 text-xs text-red-600">Delete</button>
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

                <ConfirmModal
                    open={!!deleteTarget}
                    title="Delete exam session"
                    message={`Delete "${deleteTarget?.name}"? All entered results will be lost.`}
                    confirmLabel="Delete"
                    dangerous
                    onConfirm={() => router.delete(`/admin/results/sessions/${deleteTarget.id}`, { onSuccess: () => setDelete(null) })}
                    onCancel={() => setDelete(null)}
                />
            </AdminLayout>
        </>
    )
}
