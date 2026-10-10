import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../../components/layout/AdminLayout'
import { useLabels } from '../../../hooks/useLabels'

export default function TeacherResultsIndex({ sessions }) {
    const labels = useLabels()

    return (
        <>
            <Head title="Results Entry" />
            <AdminLayout title="Results Entry">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Results Entry</h2>
                            <p className="page-subtitle">Enter scores for the subjects you teach.</p>
                        </div>
                    </div>

                    {sessions.length === 0 && (
                        <div className="card p-6 text-sm text-slate-600">
                            There are no exam sessions available to you yet, or you have not been assigned any subjects.
                            Ask an administrator to assign your subjects and create the exam session.
                        </div>
                    )}

                    {sessions.map(session => (
                        <div key={session.id} className="card overflow-hidden">
                            <div className="flex flex-wrap items-center justify-between gap-2 px-5 py-3 bg-slate-50 border-b border-slate-200">
                                <div>
                                    <span className="font-semibold text-slate-800">{session.name}</span>
                                    <span className="ml-3 text-sm text-slate-500">{session.class?.name} · {session.year}</span>
                                </div>
                                {session.is_published
                                    ? <span className="badge-green text-xs">Published — locked</span>
                                    : <span className="badge-blue text-xs">Open for entry</span>}
                            </div>
                            <div className="divide-y divide-slate-100">
                                {session.entries.map(entry => (
                                    <div key={`${entry.subject_id}-${entry.stream_id ?? 'all'}`} className="flex items-center justify-between px-5 py-3">
                                        <div>
                                            <p className="text-sm font-medium text-slate-800">{entry.subject_name}</p>
                                            <p className="text-xs text-slate-400">
                                                {entry.stream_name ? `${labels.stream}: ${entry.stream_name}` : `Entire ${labels.class.toLowerCase()}`}
                                            </p>
                                        </div>
                                        <Link href={entry.url} className="btn-secondary text-sm">
                                            {session.is_published ? 'View' : 'Enter scores'}
                                        </Link>
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            </AdminLayout>
        </>
    )
}
