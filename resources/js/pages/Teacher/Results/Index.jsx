import { Head, Link, router } from '@inertiajs/react'
import { ProgressBar } from '../../../components/dashboard/MetricSections'
import AdminLayout from '../../../components/layout/AdminLayout'
import { useLabels, useLearnerTerms } from '../../../hooks/useLabels'

export default function TeacherResultsIndex({ sessions }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const labels = useLabels()

    return (
        <>
            <Head title="Results Entry" />
            <AdminLayout title="Results Entry">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Results Entry</h2>
                            <p className="page-subtitle">
                                Enter scores for the subjects you teach. One score per {learnerTerm} per exam
                                session (no separate CA/exam split). Drafts save and can be resumed;
                                submitting locks the marks until your Level Admin returns them.
                            </p>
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
                                    <div key={`${entry.subject_id}-${entry.stream_id ?? 'all'}`} className="px-5 py-3">
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <div>
                                                <p className="text-sm font-medium text-slate-800">{entry.subject_name}</p>
                                                <p className="text-xs text-slate-400">
                                                    {entry.stream_name ? `${labels.stream}: ${entry.stream_name}` : `Entire ${labels.class.toLowerCase()}`}
                                                    {entry.progress ? ` · max mark ${entry.progress.max_mark} · pass ${entry.progress.pass_mark}` : ''}
                                                    {entry.progress?.average_pct !== null && entry.progress?.average_pct !== undefined ? ` · average ${entry.progress.average_pct}%` : ''}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <span className={entry.submission_status === 'submitted' ? 'badge-green text-xs' : entry.submission_status === 'returned' ? 'badge-red text-xs' : 'badge-gray text-xs'}>
                                                    {session.is_published ? 'published' : entry.submission_status}
                                                </span>
                                                <Link href={entry.url} className="btn-secondary text-sm">
                                                    {session.is_published || entry.submission_status === 'submitted' ? 'View' : entry.progress?.entered > 0 ? 'Resume draft' : 'Enter scores'}
                                                </Link>
                                                {!session.is_published && entry.submission_status !== 'submitted' && (
                                                    <button type="button" className="btn-primary text-sm"
                                                        disabled={!entry.progress || entry.progress.missing > 0}
                                                        title={entry.progress?.missing > 0 ? `${entry.progress.missing} mark(s) still missing` : 'Submit for review'}
                                                        onClick={() => router.post(entry.submit_url, {
                                                            exam_session_id: session.id,
                                                            subject_id: entry.subject_id,
                                                            stream_id: entry.stream_id,
                                                        }, { preserveScroll: true })}>
                                                        Submit marks
                                                    </button>
                                                )}
                                            </div>
                                        </div>
                                        {entry.progress && (
                                            <div className="mt-2">
                                                <ProgressBar percent={entry.progress.percent_complete}
                                                    label={`${entry.progress.entered}/${entry.progress.expected} entered · ${entry.progress.missing} missing`} />
                                                {entry.progress.missing_students?.length > 0 && (
                                                    <p className="text-xs text-amber-700 mt-1">
                                                        Missing: {entry.progress.missing_students.map(m => m.name).join(', ')}
                                                    </p>
                                                )}
                                                {entry.submission_status === 'returned' && entry.return_reason && (
                                                    <p className="text-xs text-red-700 mt-1">Returned for correction: {entry.return_reason}</p>
                                                )}
                                            </div>
                                        )}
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
